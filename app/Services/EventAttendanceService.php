<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Prospek;
use App\Models\ProspekTimeline;
use App\Models\Sekolah;
use App\Models\User;
use App\Support\WhatsAppHelper;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EventAttendanceService
{
    /**
     * Resolve an Event by its existing QR token (EVT-QR-...).
     */
    public function resolveEventByQrToken(?string $qrToken): ?Event
    {
        $token = trim((string) $qrToken);
        if ($token === '') {
            return null;
        }

        return Event::with(['type', 'sekolah', 'perusahaan', 'prodi', 'penanggungJawab'])
            ->where('qr_code', $token)
            ->first();
    }

    /**
     * Register a participant on an Event without marking attendance yet (status: terdaftar).
     * Prevents duplicates at the database level via unique (event_id, participant_key).
     */
    public function registerParticipant(Event $event, array $data, ?User $actor = null, string $source = 'manual'): array
    {
        return DB::transaction(function () use ($event, $data, $actor, $source) {
            $prospek = null;
            if (!empty($data['prospek_id'])) {
                $prospek = Prospek::find((int) $data['prospek_id']);
            }

            $nama = trim((string) ($data['nama'] ?? ($prospek?->pic ?: $prospek?->name ?: '')));
            $rawWa = $data['no_whatsapp'] ?? ($prospek?->whatsapp ?: $prospek?->pic_phone);
            $formattedWa = WhatsAppHelper::formatForDatabase($rawWa) ?: ($rawWa ?: '-');
            $email = isset($data['email']) ? trim((string) $data['email']) : null;

            if (!$prospek && $formattedWa && $formattedWa !== '-') {
                $prospek = Prospek::where('whatsapp', $formattedWa)->first();
            }

            if (!$prospek && !empty($data['create_prospek'])) {
                $prospek = $this->findOrCreateProspekFromEvent($event, array_merge($data, [
                    'nama'        => $nama,
                    'no_whatsapp' => $formattedWa,
                ]), false);
            }

            $key = EventParticipant::makeParticipantKey($formattedWa !== '-' ? $formattedWa : null, $prospek?->id, $email, $nama);

            $existing = $this->findExistingLocked($event->id, $key, $prospek?->id);
            if ($existing) {
                return [
                    'status'             => 'duplicate',
                    'already_registered' => true,
                    'already_attended'   => $existing->status_kehadiran === EventParticipant::STATUS_HADIR,
                    'participant'        => $existing,
                    'prospek'            => $prospek ?? $existing->prospek,
                    'event'              => $event,
                ];
            }

            try {
                $participant = EventParticipant::create([
                    'event_id'          => $event->id,
                    'prospek_id'        => $prospek?->id,
                    'user_id'           => $data['user_id'] ?? null,
                    'nama'              => $nama,
                    'email'             => $email,
                    'no_whatsapp'       => $formattedWa,
                    'participant_key'   => $key,
                    'asal_instansi'     => $data['asal_instansi'] ?? ($prospek?->sekolah?->nama ?? $prospek?->perusahaan?->nama ?? $event->nama_institusi),
                    'asal_kelas'        => $data['asal_kelas'] ?? $prospek?->asal_kelas,
                    'prodi_id'          => $data['prodi_id'] ?? $prospek?->prodi_id ?? $event->prodi_id,
                    'kelas'             => $data['kelas'] ?? $prospek?->kelas,
                    'status_kehadiran'  => EventParticipant::STATUS_TERDAFTAR,
                    'registered_at'     => now(),
                    'attendance_source' => $source,
                    'notes'             => $data['notes'] ?? null,
                    'created_by'        => $actor?->id,
                ]);
            } catch (QueryException $e) {
                if ($this->isUniqueViolation($e)) {
                    $duplicate = $this->findExistingLocked($event->id, $key, $prospek?->id);
                    return [
                        'status'             => 'duplicate',
                        'already_registered' => true,
                        'already_attended'   => $duplicate?->status_kehadiran === EventParticipant::STATUS_HADIR,
                        'participant'        => $duplicate,
                        'prospek'            => $prospek ?? $duplicate?->prospek,
                        'event'              => $event,
                    ];
                }
                throw $e;
            }

            return [
                'status'             => 'registered',
                'already_registered' => false,
                'already_attended'   => false,
                'participant'        => $participant,
                'prospek'            => $prospek,
                'event'              => $event,
            ];
        });
    }

    /**
     * Check-in an attendee via an Event's existing QR Code (EVT-QR-...).
     * Automatically links or creates a Prospek from the event attendance and enforces
     * single attendance per participant per event via DB unique constraint + row locking.
     */
    public function checkInByQr(string $qrToken, array $data, ?User $actor = null, string $source = 'qr_scan'): array
    {
        $event = $this->resolveEventByQrToken($qrToken);
        if (!$event) {
            return [
                'status'  => 'invalid_qr',
                'message' => 'Kode QR Event tidak valid atau tidak ditemukan.',
            ];
        }

        if (in_array(strtolower((string) $event->status), ['cancelled', 'batal'], true)) {
            return [
                'status'  => 'cancelled_event',
                'message' => 'Event "' . ($event->name ?: $event->nama) . '" telah dibatalkan.',
                'event'   => $event,
            ];
        }

        return DB::transaction(function () use ($event, $data, $actor, $source) {
            $prospek = $this->findOrCreateProspekFromEvent($event, $data, true);

            $nama = trim((string) ($data['nama'] ?? ($prospek?->pic ?: $prospek?->name ?: 'Peserta Event')));
            $rawWa = $data['no_whatsapp'] ?? ($prospek?->whatsapp ?: $prospek?->pic_phone);
            $formattedWa = WhatsAppHelper::formatForDatabase($rawWa) ?: ($rawWa ?: '-');
            $email = isset($data['email']) ? trim((string) $data['email']) : null;

            $key = EventParticipant::makeParticipantKey($formattedWa !== '-' ? $formattedWa : null, $prospek?->id, $email, $nama);

            $existing = $this->findExistingLocked($event->id, $key, $prospek?->id);
            if ($existing) {
                if ($existing->status_kehadiran === EventParticipant::STATUS_HADIR) {
                    return [
                        'status'           => 'already_attended',
                        'already_attended' => true,
                        'participant'      => $existing,
                        'prospek'          => $prospek ?? $existing->prospek,
                        'event'            => $event,
                        'message'          => 'Peserta sudah tercatat hadir sebelumnya pada ' . ($existing->attended_at?->format('d M Y H:i') ?? '-') . '.',
                    ];
                }

                $existing->update([
                    'prospek_id'        => $existing->prospek_id ?? $prospek?->id,
                    'status_kehadiran'  => EventParticipant::STATUS_HADIR,
                    'attended_at'       => now(),
                    'attendance_source' => $source,
                    'qr_token_used'     => $event->qr_code,
                    'asal_instansi'     => $data['asal_instansi'] ?? $existing->asal_instansi,
                    'asal_kelas'        => $data['asal_kelas'] ?? $existing->asal_kelas,
                    'prodi_id'          => $data['prodi_id'] ?? $existing->prodi_id,
                    'kelas'             => $data['kelas'] ?? $existing->kelas,
                ]);

                if ($prospek) {
                    $this->logCheckInTimeline($prospek, $event, $actor);
                }

                return [
                    'status'           => 'checked_in',
                    'already_attended' => false,
                    'participant'      => $existing->fresh(),
                    'prospek'          => $prospek ?? $existing->prospek,
                    'event'            => $event,
                    'message'          => 'Kehadiran berhasil dicatat melalui scan QR Event.',
                ];
            }

            try {
                $participant = EventParticipant::create([
                    'event_id'          => $event->id,
                    'prospek_id'        => $prospek?->id,
                    'user_id'           => $data['user_id'] ?? null,
                    'nama'              => $nama,
                    'email'             => $email,
                    'no_whatsapp'       => $formattedWa,
                    'participant_key'   => $key,
                    'asal_instansi'     => $data['asal_instansi'] ?? ($prospek?->sekolah?->nama ?? $prospek?->perusahaan?->nama ?? $event->nama_institusi),
                    'asal_kelas'        => $data['asal_kelas'] ?? $prospek?->asal_kelas,
                    'prodi_id'          => $data['prodi_id'] ?? $prospek?->prodi_id ?? $event->prodi_id,
                    'kelas'             => $data['kelas'] ?? $prospek?->kelas,
                    'status_kehadiran'  => EventParticipant::STATUS_HADIR,
                    'registered_at'     => now(),
                    'attended_at'       => now(),
                    'attendance_source' => $source,
                    'qr_token_used'     => $event->qr_code,
                    'notes'             => $data['notes'] ?? null,
                    'created_by'        => $actor?->id,
                ]);
            } catch (QueryException $e) {
                if ($this->isUniqueViolation($e)) {
                    $duplicate = $this->findExistingLocked($event->id, $key, $prospek?->id);
                    return [
                        'status'           => 'already_attended',
                        'already_attended' => true,
                        'participant'      => $duplicate,
                        'prospek'          => $prospek ?? $duplicate?->prospek,
                        'event'            => $event,
                        'message'          => 'Peserta sudah tercatat hadir untuk event ini.',
                    ];
                }
                throw $e;
            }

            if ($prospek) {
                $this->logCheckInTimeline($prospek, $event, $actor);
            }

            return [
                'status'           => 'checked_in',
                'already_attended' => false,
                'participant'      => $participant,
                'prospek'          => $prospek,
                'event'            => $event,
                'message'          => 'Kehadiran & data prospek dari absensi QR Event berhasil dicatat.',
            ];
        });
    }

    /**
     * Find or create a Prospek record linked to this Event.
     */
    protected function findOrCreateProspekFromEvent(Event $event, array $data, bool $logTimeline): ?Prospek
    {
        if (!empty($data['prospek_id'])) {
            $prospek = Prospek::find((int) $data['prospek_id']);
            if ($prospek) {
                if (empty($prospek->source_event_id)) {
                    $prospek->source_event_id = $event->id;
                    $prospek->save();
                }
                return $prospek;
            }
        }

        $rawWa = $data['no_whatsapp'] ?? null;
        $formattedWa = $rawWa ? WhatsAppHelper::formatForDatabase($rawWa) : null;
        $nama = trim((string) ($data['nama'] ?? ''));

        if (!$formattedWa && $nama === '') {
            return null;
        }

        if ($formattedWa) {
            $existing = Prospek::where('whatsapp', $formattedWa)->first();
            if ($existing) {
                $updates = [];
                if (empty($existing->source_event_id)) {
                    $updates['source_event_id'] = $event->id;
                }
                if (!empty($data['prodi_id']) && empty($existing->prodi_id) && $data['prodi_id'] !== 'lainnya') {
                    $updates['prodi_id'] = $data['prodi_id'];
                }
                if (!empty($data['kelas']) && empty($existing->kelas)) {
                    $updates['kelas'] = $data['kelas'];
                }
                if (!empty($updates)) {
                    $existing->update($updates);
                }

                return $existing;
            }
        }

        if ($nama === '' || !$formattedWa) {
            return null;
        }

        $sekolahId = $data['sekolah_id'] ?? $event->sekolah_id;
        $wilayahId = $event->sekolah?->wilayah_id ?? $event->eo?->wilayah_id;
        $instansiName = trim((string) ($data['asal_instansi'] ?? ''));

        if (!$sekolahId && !empty($data['sekolah_manual'])) {
            $manualSchool = trim((string) $data['sekolah_manual']);
            $matched = Sekolah::whereRaw('LOWER(nama) = ?', [strtolower($manualSchool)])->first();
            if ($matched) {
                $sekolahId = $matched->id;
                $wilayahId = $matched->wilayah_id;
                $instansiName = $matched->nama;
            } else {
                $newSchool = Sekolah::create([
                    'kode'   => 'SCH-' . strtoupper(Str::random(6)),
                    'nama'   => $manualSchool,
                    'status' => 'Aktif',
                ]);
                $sekolahId = $newSchool->id;
                $instansiName = $newSchool->nama;
            }
        } elseif ($sekolahId && $instansiName === '') {
            $sec = Sekolah::find($sekolahId);
            if ($sec) {
                $instansiName = $sec->nama;
                $wilayahId = $sec->wilayah_id;
            }
        }

        $eventName = $event->name ?: ($event->nama ?: 'Event PMB');
        $prospekName = $instansiName !== '' ? $instansiName : $nama;
        $prodiId = (!empty($data['prodi_id']) && $data['prodi_id'] !== 'lainnya') ? $data['prodi_id'] : $event->prodi_id;

        $prospek = Prospek::create([
            'name'            => $prospekName,
            'whatsapp'        => $formattedWa,
            'wa_ortu'         => isset($data['wa_ortu']) ? WhatsAppHelper::formatForDatabase($data['wa_ortu']) : null,
            'pic'             => $nama,
            'pic_phone'       => $formattedWa,
            'type'            => $event->perusahaan_id ? 'Corporate' : 'Sekolah',
            'sekolah_id'      => $sekolahId,
            'perusahaan_id'   => $event->perusahaan_id,
            'wilayah_id'      => $wilayahId,
            'asal_kelas'      => $data['asal_kelas'] ?? null,
            'prodi_id'        => $prodiId,
            'prodi_lainnya'   => (!empty($data['prodi_id']) && $data['prodi_id'] === 'lainnya') ? ($data['prodi_lainnya'] ?? null) : null,
            'kelas'           => $data['kelas'] ?? 'Reguler',
            'status'          => 'BARU',
            'stage_number'    => 1,
            'source'          => Prospek::SOURCE_PRESENSI_SISWA,
            'source_event_id' => $event->id,
            'notes'           => 'Masuk otomatis melalui absensi QR Event: ' . $eventName,
            'owner_id'        => null,
            'sales_id'        => null,
            'cs_id'           => null,
            'status_takeover' => 'Belum Di-takeover',
            'takeover_by_id'  => null,
            'takeover_at'     => null,
        ]);

        if ($logTimeline) {
            ProspekTimeline::create([
                'prospek_id'   => $prospek->id,
                'user_id'      => null,
                'title'        => 'Prospek Masuk via Absensi QR Event',
                'notes'        => 'Terdaftar & hadir otomatis pada kegiatan "' . $eventName . '" (' . $event->qr_code . ').',
                'status_after' => $prospek->status,
                'time'         => now(),
            ]);
        }

        return $prospek;
    }

    protected function logCheckInTimeline(Prospek $prospek, Event $event, ?User $actor = null): void
    {
        $eventName = $event->name ?: ($event->nama ?: 'Event PMB');
        $alreadyLoggedToday = ProspekTimeline::where('prospek_id', $prospek->id)
            ->where('title', 'Hadir Event via Scan QR')
            ->where('notes', 'like', '%' . $event->qr_code . '%')
            ->exists();

        if ($alreadyLoggedToday) {
            return;
        }

        ProspekTimeline::create([
            'prospek_id'   => $prospek->id,
            'user_id'      => $actor?->id,
            'title'        => 'Hadir Event via Scan QR',
            'notes'        => 'Scan QR absensi kegiatan "' . $eventName . '" (' . $event->qr_code . ').',
            'status_after' => $prospek->status,
            'time'         => now(),
        ]);
    }

    protected function findExistingLocked(int $eventId, string $participantKey, ?int $prospekId): ?EventParticipant
    {
        return EventParticipant::where('event_id', $eventId)
            ->where(function ($q) use ($participantKey, $prospekId) {
                $q->where('participant_key', $participantKey);
                if ($prospekId) {
                    $q->orWhere('prospek_id', $prospekId);
                }
            })
            ->lockForUpdate()
            ->first();
    }

    protected function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? '';
        $code = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000' || $sqlState === '23505' || in_array($code, [1062, 19], true);
    }
}
