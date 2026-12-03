<?php

namespace App\Http\Controllers\Eo;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\MasterData;
use App\Models\User;
use App\Models\Prodi;
use App\Models\Sekolah;
use App\Models\Perusahaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Notifications\EventNotification;
use App\Services\EventAssignmentService;
use App\Services\GoogleCalendarService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventController extends Controller
{
    protected EventAssignmentService $assignmentService;
    protected GoogleCalendarService $calendarService;

    public function __construct(EventAssignmentService $assignmentService, GoogleCalendarService $calendarService)
    {
        $this->assignmentService = $assignmentService;
        $this->calendarService = $calendarService;
    }

    public function index()
    {
        $user = Auth::user();
        $pageTitle = 'Kelola Event';
        $currentUser = [
            'name' => $user->name,
            'role' => $user->role,
            'role_label' => strtoupper($user->role),
            'avatar' => $user->initials,
            'avatar_url' => $user->avatar_url,
        ];

        $events = Event::with(['type', 'spvs.wilayah', 'sales', 'dosen', 'prodi', 'sekolah', 'perusahaan'])
            ->whereNotNull('type_id')
            ->orderBy('tanggal_mulai', 'desc')
            ->paginate(25);

        $eventTypes  = MasterData::where('type', 'jenis_event')->where('status', 'Aktif')->get();
        $spvs        = User::whereIn('role', ['SPV', 'Supervisor Marketing', 'Supervisor'])
                           ->where('status', 'Aktif')
                           ->with('wilayah')
                           ->orderBy('name')
                           ->get();
        $otherEos    = User::where('role', 'EO')
                           ->where('status', 'Aktif')
                           ->where('id', '!=', $user->id)
                           ->orderBy('name')
                           ->get();
        $dosens      = User::whereIn('role', ['Dosen', 'Staff', 'Admin', 'SPV'])->where('status', 'Aktif')->get();
        $prodis      = Prodi::where('status', 'Aktif')->orderBy('nama')->get();
        $sekolahs    = Sekolah::where('status', 'Aktif')->orderBy('nama')->get();
        $perusahaans = Perusahaan::where('status', 'Aktif')->orderBy('nama')->get();
        $salesList   = User::where('role', 'Sales')->where('status', 'Aktif')->orderBy('name')->get();

        return view('eo.events.index', compact('pageTitle', 'currentUser', 'events', 'eventTypes', 'spvs', 'otherEos', 'dosens', 'prodis', 'sekolahs', 'perusahaans', 'salesList'));
    }

    public function show($id)
    {
        $event = Event::with(['type', 'spvs.wilayah', 'sales', 'dosen', 'prodi', 'sekolah', 'perusahaan'])
            ->whereNotNull('type_id')
            ->findOrFail($id);

        Gate::authorize('view', $event);

        if (request()->wantsJson()) {
            return response()->json($event);
        }

        return redirect()->route('eo.events.index');
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Event::class);

        $request->validate([
            'name'           => 'required|string|max:255',
            'type_id'        => 'required|exists:master_data,id',
            'tanggal'        => 'required|date',
            'waktu_mulai'    => 'required|date_format:H:i',
            'waktu_selesai'  => 'required|date_format:H:i|after:waktu_mulai',
            'lokasi'         => 'required|string|max:255',
            'spvs'           => 'nullable|array',
            'spvs.*'         => 'exists:users,id',
            'sales'          => 'nullable|array',
            'sales.*'        => [
                'required',
                Rule::exists('users', 'id')->where(function ($query) {
                    $query->where('role', 'Sales');
                }),
            ],
            'deskripsi'      => 'nullable|string',
            'dosen_id'       => 'nullable|exists:users,id',
            'dosen_pemateri' => 'nullable|string|max:255',
            'prodi_id'       => 'nullable|exists:prodis,id',
            'sekolah_id'     => 'nullable|exists:sekolahs,id',
            'perusahaan_id'  => 'nullable|exists:perusahaans,id',
            'jenis_institusi'=> 'nullable|in:Sekolah,Perusahaan',
            'nama_institusi' => 'nullable|string|max:255',
            'alamat'         => 'nullable|string|max:500',
            'pic_name'       => 'nullable|string|max:255',
            'pic_whatsapp'   => ['nullable', 'string', 'max:25', new \App\Rules\IndonesianWhatsApp(allowEmpty: true)],
            'penanggung_jawab_id'    => 'nullable|exists:users,id',
            'status'                 => 'nullable|string|in:Scheduled,Rencana,Sedang Berjalan,Selesai,Completed,Cancelled,Batal',
            'jumlah_peserta'         => 'nullable|integer|min:0|max:1000000',
            'jumlah_calon_mahasiswa' => 'nullable|integer|min:0|max:1000000',
            'hasil_capaian'          => 'nullable|string|max:5000',
            'evaluasi_catatan'       => 'nullable|string|max:5000',
            'dokumentasi'            => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ], [
            'waktu_selesai.after'  => 'Waktu selesai harus setelah waktu mulai.',
            'sales.*.exists'       => 'User yang ditugaskan tidak valid.',
        ]);

        $assignedUserIds = [];
        if ($request->filled('assign_type')) {
            $request->validate([
                'assign_type'   => 'required|in:spv,eo,self',
                'spv_id'        => 'required_if:assign_type,spv|nullable|exists:users,id',
                'eo_partner_id' => 'required_if:assign_type,eo|nullable|exists:users,id',
            ], [
                'spv_id.required_if'        => 'Silakan pilih Supervisor (SPV) yang ditugaskan.',
                'eo_partner_id.required_if' => 'Silakan pilih Rekan EO yang ditugaskan.',
            ]);

            if ($request->assign_type === 'spv') {
                $assignedUserIds = [$request->spv_id];
            } elseif ($request->assign_type === 'eo') {
                $assignedUserIds = [$request->eo_partner_id];
            } else {
                $assignedUserIds = [Auth::id()];
            }
        } elseif ($request->has('spvs')) {
            $request->validate([
                'spvs'   => 'required|array|min:1',
                'spvs.*' => 'exists:users,id',
            ], [
                'spvs.required' => 'Minimal satu penanggung jawab harus dipilih.',
                'spvs.min'      => 'Minimal satu penanggung jawab harus dipilih.',
            ]);
            $assignedUserIds = $request->spvs;
        } else {
            $assignedUserIds = [];
        }

        // Check if event type is Training
        $type = MasterData::find($request->type_id);
        $isTraining = ($type && stripos($type->nama, 'training') !== false) || 
                      stripos($request->name, 'training') !== false ||
                      $request->boolean('is_training');

        if ($isTraining && empty($request->dosen_id) && empty($request->dosen_pemateri)) {
            throw ValidationException::withMessages([
                'dosen_id' => 'Dosen Pemateri wajib diisi untuk event Training.'
            ]);
        }

        DB::transaction(function () use ($request, $assignedUserIds) {
            $dokumentasiPath = null;
            if ($request->hasFile('dokumentasi') && $request->file('dokumentasi')->isValid()) {
                $dokumentasiPath = $request->file('dokumentasi')->store('events/dokumentasi', 'public');
            }

            $event = Event::create([
                'name'            => $request->name,
                'nama'            => $request->name,
                'type_id'         => $request->type_id,
                'tanggal'         => $request->tanggal,
                'waktu_mulai'     => $request->waktu_mulai,
                'waktu_selesai'   => $request->waktu_selesai,
                'tanggal_mulai'   => $request->tanggal . ' ' . $request->waktu_mulai . ':00',
                'tanggal_selesai' => $request->tanggal . ' ' . $request->waktu_selesai . ':00',
                'lokasi'          => $request->lokasi,
                'deskripsi'       => $request->deskripsi,
                'eo_id'           => Auth::id(),
                'penanggung_jawab_id'    => $request->input('penanggung_jawab_id') ?: ($assignedUserIds[0] ?? Auth::id()),
                'status'                 => $request->input('status') ?: 'Scheduled',
                'jumlah_peserta'         => (int) $request->input('jumlah_peserta', 0),
                'jumlah_calon_mahasiswa' => (int) $request->input('jumlah_calon_mahasiswa', 0),
                'hasil_capaian'          => $request->input('hasil_capaian'),
                'evaluasi_catatan'       => $request->input('evaluasi_catatan'),
                'dokumentasi'            => $dokumentasiPath,
                'dosen_id'        => $request->dosen_id,
                'dosen_pemateri'  => $request->dosen_pemateri,
                'prodi_id'        => $request->prodi_id,
                'sekolah_id'      => $request->sekolah_id,
                'perusahaan_id'   => $request->perusahaan_id,
                'jenis_institusi' => $request->jenis_institusi,
                'nama_institusi'  => $request->nama_institusi,
                'alamat'          => $request->alamat,
                'pic_name'        => $request->pic_name,
                'pic_whatsapp'    => \App\Support\WhatsAppHelper::formatForDatabase($request->pic_whatsapp),
                'qr_code'         => Event::generateUniqueQrToken(),
            ]);

            if (!empty($assignedUserIds)) {
                $event->spvs()->sync($assignedUserIds);

                $assignedUsers = User::whereIn('id', $assignedUserIds)->get();
                foreach ($assignedUsers as $assignedUser) {
                    if (in_array($assignedUser->role, ['SPV', 'Supervisor Marketing', 'Supervisor'])) {
                        $assignedUser->notify(new EventNotification($event, 'assigned_spv'));
                    } elseif ($assignedUser->id === Auth::id()) {
                        $assignedUser->notify(new \App\Notifications\CrmActivityNotification(
                            title: "Penugasan Event Mandiri",
                            message: "Anda ditugaskan memegang event '{$event->name}' secara mandiri.",
                            type: 'info',
                            link: '/calendar',
                            icon: '',
                            senderName: Auth::user()->name,
                            senderRole: 'EO',
                            action: 'event_assigned_self'
                        ));
                    } else {
                        $assignedUser->notify(new \App\Notifications\CrmActivityNotification(
                            title: "Penugasan Event Baru",
                            message: "Anda ditugaskan pada event '{$event->name}' oleh " . Auth::user()->name . ".",
                            type: 'info',
                            link: '/calendar',
                            icon: '',
                            senderName: Auth::user()->name,
                            senderRole: 'EO',
                            action: 'event_assigned_eo'
                        ));
                    }
                }
            }

            if (!empty($request->sales)) {
                foreach ($request->sales as $salesId) {
                    $event->sales()->attach($salesId, ['assigned_by_spv_id' => Auth::id()]);
                    $salesUser = User::find($salesId);
                    if ($salesUser) {
                        $this->calendarService->syncSalesEvent($event, $salesUser);
                        $salesUser->notify(new \App\Notifications\CrmActivityNotification(
                            title: "Penugasan Event Baru",
                            message: "Anda ditugaskan ke event '{$event->name}' oleh Event Organizer (" . Auth::user()->name . ").",
                            type: 'info',
                            link: '/calendar',
                            icon: '',
                            senderName: Auth::user()->name,
                            senderRole: 'EO',
                            action: 'event_assigned_sales'
                        ));
                    }
                }
            }

            // Notifikasi ke Head of Marketing (HM)
            $hms = User::where('role', 'HM')->where('status', 'Aktif')->get();
            foreach ($hms as $hm) {
                if ($hm->id !== Auth::id()) {
                    $hm->notify(new \App\Notifications\CrmActivityNotification(
                        title: "Event Baru Dijadwalkan",
                        message: "EO " . Auth::user()->name . " telah menjadwalkan event baru: '{$event->name}'.",
                        type: 'info',
                        link: '/calendar',
                        icon: '',
                        senderName: Auth::user()->name,
                        senderRole: 'EO',
                        action: 'event_created_hm'
                    ));
                }
            }
        });

        if ($request->input('redirect_to') === 'rekap') {
            return redirect()->route('events.rekap.index')->with('success', 'Event berhasil dibuat.');
        }

        return redirect()->route('eo.events.index')->with('success', 'Event berhasil dibuat.');
    }

    public function update(Request $request, $id)
    {
        $event = Event::whereNotNull('type_id')->findOrFail($id);

        Gate::authorize('update', $event);

        $request->validate([
            'name'           => 'required|string|max:255',
            'type_id'        => 'required|exists:master_data,id',
            'tanggal'        => 'required|date',
            'waktu_mulai'    => 'required|date_format:H:i',
            'waktu_selesai'  => 'required|date_format:H:i|after:waktu_mulai',
            'lokasi'         => 'required|string|max:255',
            'spvs'           => 'nullable|array',
            'spvs.*'         => 'exists:users,id',
            'sales'          => 'nullable|array',
            'sales.*'        => 'exists:users,id',
            'deskripsi'      => 'nullable|string',
            'dosen_id'       => 'nullable|exists:users,id',
            'dosen_pemateri' => 'nullable|string|max:255',
            'prodi_id'       => 'nullable|exists:prodis,id',
            'sekolah_id'     => 'nullable|exists:sekolahs,id',
            'perusahaan_id'  => 'nullable|exists:perusahaans,id',
            'jenis_institusi'=> 'nullable|in:Sekolah,Perusahaan',
            'nama_institusi' => 'nullable|string|max:255',
            'alamat'         => 'nullable|string|max:500',
            'pic_name'       => 'nullable|string|max:255',
            'pic_whatsapp'   => ['nullable', 'string', 'max:25', new \App\Rules\IndonesianWhatsApp(allowEmpty: true)],
            'penanggung_jawab_id'    => 'nullable|exists:users,id',
            'status'                 => 'nullable|string|in:Scheduled,Rencana,Sedang Berjalan,Selesai,Completed,Cancelled,Batal',
            'jumlah_peserta'         => 'nullable|integer|min:0|max:1000000',
            'jumlah_calon_mahasiswa' => 'nullable|integer|min:0|max:1000000',
            'hasil_capaian'          => 'nullable|string|max:5000',
            'evaluasi_catatan'       => 'nullable|string|max:5000',
            'dokumentasi'            => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ], [
            'waktu_selesai.after'  => 'Waktu selesai harus setelah waktu mulai.',
            'sales.*.exists'       => 'User yang ditugaskan tidak valid.',
        ]);

        $assignedUserIds = [];
        if ($request->filled('assign_type')) {
            $request->validate([
                'assign_type'   => 'required|in:spv,eo,self',
                'spv_id'        => 'required_if:assign_type,spv|nullable|exists:users,id',
                'eo_partner_id' => 'required_if:assign_type,eo|nullable|exists:users,id',
            ], [
                'spv_id.required_if'        => 'Silakan pilih Supervisor (SPV) yang ditugaskan.',
                'eo_partner_id.required_if' => 'Silakan pilih Rekan EO yang ditugaskan.',
            ]);

            if ($request->assign_type === 'spv') {
                $assignedUserIds = [$request->spv_id];
            } elseif ($request->assign_type === 'eo') {
                $assignedUserIds = [$request->eo_partner_id];
            } else {
                $assignedUserIds = [Auth::id()];
            }
        } elseif ($request->has('spvs')) {
            $request->validate([
                'spvs'   => 'required|array|min:1',
                'spvs.*' => 'exists:users,id',
            ], [
                'spvs.required' => 'Minimal satu penanggung jawab harus dipilih.',
                'spvs.min'      => 'Minimal satu penanggung jawab harus dipilih.',
            ]);
            $assignedUserIds = $request->spvs;
        } else {
            $assignedUserIds = null;
        }

        // Check if event type is Training
        $type = MasterData::find($request->type_id);
        $isTraining = ($type && stripos($type->nama, 'training') !== false) || 
                      stripos($request->name, 'training') !== false ||
                      $request->boolean('is_training');

        if ($isTraining && empty($request->dosen_id) && empty($request->dosen_pemateri)) {
            throw ValidationException::withMessages([
                'dosen_id' => 'Dosen Pemateri wajib diisi untuk event Training.'
            ]);
        }

        DB::transaction(function () use ($request, $event, $assignedUserIds) {
            $oldStart = \Carbon\Carbon::parse($event->tanggal_mulai);
            $oldEnd = \Carbon\Carbon::parse($event->tanggal_selesai);

            $isTimeChanged = $oldStart->format('Y-m-d') !== $request->tanggal ||
                             $oldStart->format('H:i') !== $request->waktu_mulai ||
                             $oldEnd->format('H:i') !== $request->waktu_selesai;

            $updatePayload = [
                'name'            => $request->name,
                'nama'            => $request->name,
                'type_id'         => $request->type_id,
                'tanggal'         => $request->tanggal,
                'waktu_mulai'     => $request->waktu_mulai,
                'waktu_selesai'   => $request->waktu_selesai,
                'tanggal_mulai'   => $request->tanggal . ' ' . $request->waktu_mulai . ':00',
                'tanggal_selesai' => $request->tanggal . ' ' . $request->waktu_selesai . ':00',
                'lokasi'          => $request->lokasi,
                'deskripsi'       => $request->deskripsi,
                'dosen_id'        => $request->dosen_id,
                'dosen_pemateri'  => $request->dosen_pemateri,
                'prodi_id'        => $request->prodi_id,
                'sekolah_id'      => $request->sekolah_id,
                'perusahaan_id'   => $request->perusahaan_id,
                'jenis_institusi' => $request->jenis_institusi,
                'nama_institusi'  => $request->nama_institusi,
                'alamat'          => $request->alamat,
                'pic_name'        => $request->pic_name,
                'pic_whatsapp'    => \App\Support\WhatsAppHelper::formatForDatabase($request->pic_whatsapp),
            ];

            if ($request->filled('penanggung_jawab_id')) {
                $updatePayload['penanggung_jawab_id'] = $request->input('penanggung_jawab_id');
            }
            if ($request->filled('status')) {
                $updatePayload['status'] = $request->input('status');
            }
            if ($request->has('jumlah_peserta')) {
                $updatePayload['jumlah_peserta'] = (int) $request->input('jumlah_peserta', 0);
            }
            if ($request->has('jumlah_calon_mahasiswa')) {
                $updatePayload['jumlah_calon_mahasiswa'] = (int) $request->input('jumlah_calon_mahasiswa', 0);
            }
            if ($request->has('hasil_capaian')) {
                $updatePayload['hasil_capaian'] = $request->input('hasil_capaian');
            }
            if ($request->has('evaluasi_catatan')) {
                $updatePayload['evaluasi_catatan'] = $request->input('evaluasi_catatan');
            }
            if ($request->hasFile('dokumentasi') && $request->file('dokumentasi')->isValid()) {
                if ($event->dokumentasi) {
                    Storage::disk('public')->delete($event->dokumentasi);
                }
                $updatePayload['dokumentasi'] = $request->file('dokumentasi')->store('events/dokumentasi', 'public');
            }

            $event->update($updatePayload);

            $oldSpvs = $event->spvs->pluck('id')->toArray();
            $newSpvs = $assignedUserIds !== null ? $assignedUserIds : $oldSpvs;
            if ($assignedUserIds !== null) {
                $event->spvs()->sync($newSpvs);
            }

            $newlyAdded = array_diff($newSpvs, $oldSpvs);
            if (!empty($newlyAdded)) {
                $addedUsers = User::whereIn('id', $newlyAdded)->get();
                foreach ($addedUsers as $assignedUser) {
                    if (in_array($assignedUser->role, ['SPV', 'Supervisor Marketing', 'Supervisor'])) {
                        $assignedUser->notify(new EventNotification($event, 'assigned_spv'));
                    } elseif ($assignedUser->id === Auth::id()) {
                        $assignedUser->notify(new \App\Notifications\CrmActivityNotification(
                            title: "Penugasan Event Mandiri",
                            message: "Anda ditugaskan memegang event '{$event->name}' secara mandiri.",
                            type: 'info',
                            link: '/calendar',
                            icon: '',
                            senderName: Auth::user()->name,
                            senderRole: 'EO',
                            action: 'event_assigned_self'
                        ));
                    } else {
                        $assignedUser->notify(new \App\Notifications\CrmActivityNotification(
                            title: "Penugasan Event Baru",
                            message: "Anda ditugaskan pada event '{$event->name}' oleh " . Auth::user()->name . ".",
                            type: 'info',
                            link: '/calendar',
                            icon: '',
                            senderName: Auth::user()->name,
                            senderRole: 'EO',
                            action: 'event_assigned_eo'
                        ));
                    }
                }
            }
            
            // If SPV is removed, their sales assignments are removed.
            $removedSpvs = array_diff($oldSpvs, $newSpvs);
            if (!empty($removedSpvs)) {
                $removedSalesIds = DB::table('event_sales')
                                     ->where('event_id', $event->id)
                                     ->whereIn('assigned_by_spv_id', $removedSpvs)
                                     ->pluck('sales_id')->toArray();
                
                foreach ($removedSalesIds as $rSalesId) {
                    $rSalesUser = User::find($rSalesId);
                    if ($rSalesUser) {
                        $this->calendarService->removeSalesEvent($event, $rSalesUser);
                    }
                }

                if (!empty($removedSalesIds)) {
                    $removedSalesUsers = User::whereIn('id', $removedSalesIds)->get();
                    \Illuminate\Support\Facades\Notification::send($removedSalesUsers, new EventNotification($event, 'assignment_removed'));
                }
            }

            // Sync direct sales if passed in request
            if ($request->has('sales')) {
                $newSalesList = $request->sales ?? [];
                $currentSalesIds = $event->sales->pluck('id')->toArray();
                $toRemove = array_diff($currentSalesIds, $newSalesList);
                $toAdd = array_diff($newSalesList, $currentSalesIds);

                foreach ($toRemove as $remId) {
                    $remUser = User::find($remId);
                    if ($remUser) {
                        $this->calendarService->removeSalesEvent($event, $remUser);
                    }
                }

                foreach ($toAdd as $addId) {
                    $event->sales()->attach($addId, ['assigned_by_spv_id' => Auth::id()]);
                    $addUser = User::find($addId);
                    if ($addUser) {
                        $this->calendarService->syncSalesEvent($event, $addUser);
                    }
                }
            }

            // Sync Calendar for all assigned Sales
            $this->calendarService->syncAllAssignedSales($event);

            // Check if time changed, validate existing sales. If invalid, remove them.
            if ($isTimeChanged) {
                $currentSales = $event->sales()->get();
                $invalidSalesIds = [];
                
                foreach ($currentSales as $salesUser) {
                    try {
                        $this->assignmentService->validateSalesSchedule(
                            $salesUser->id,
                            $request->tanggal,
                            $request->waktu_mulai,
                            $request->waktu_selesai,
                            $event->id
                        );
                    } catch (ValidationException $e) {
                        $invalidSalesIds[] = $salesUser->id;
                    }
                }
                
                if (!empty($invalidSalesIds)) {
                    foreach ($invalidSalesIds as $invId) {
                        $invUser = User::find($invId);
                        if ($invUser) {
                            $this->calendarService->removeSalesEvent($event, $invUser);
                        }
                    }

                    $invalidSalesUsers = User::whereIn('id', $invalidSalesIds)->get();
                    \Illuminate\Support\Facades\Notification::send($invalidSalesUsers, new EventNotification($event, 'assignment_removed'));
                    
                    \Illuminate\Support\Facades\Notification::send($event->spvs, new EventNotification($event, 'updated'));
                    session()->flash('warning', 'Beberapa Sales telah dihapus dari tugas karena jadwal baru menyebabkan bentrok.');
                } else {
                    \Illuminate\Support\Facades\Notification::send($event->sales, new EventNotification($event, 'updated'));
                    \Illuminate\Support\Facades\Notification::send($event->spvs, new EventNotification($event, 'updated'));
                }
            } else {
                \Illuminate\Support\Facades\Notification::send($event->sales, new EventNotification($event, 'updated'));
                \Illuminate\Support\Facades\Notification::send($event->spvs, new EventNotification($event, 'updated'));
            }
        });

        if ($request->input('redirect_to') === 'rekap') {
            return redirect()->route('events.rekap.index')->with('success', 'Event berhasil diperbarui.');
        }

        return redirect()->route('eo.events.index')->with('success', 'Event berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $event = Event::whereNotNull('type_id')->findOrFail($id);

        Gate::authorize('delete', $event);
        
        \Illuminate\Support\Facades\Notification::send($event->spvs, new EventNotification($event, 'cancelled'));
        \Illuminate\Support\Facades\Notification::send($event->sales, new EventNotification($event, 'cancelled'));
        
        foreach ($event->sales as $salesUser) {
            $this->calendarService->removeSalesEvent($event, $salesUser);
        }

        if ($event->dokumentasi) {
            Storage::disk('public')->delete($event->dokumentasi);
        }

        $event->spvs()->detach();
        $event->sales()->detach();

        $event->delete();
        
        if (request()->input('redirect_to') === 'rekap') {
            return redirect()->route('events.rekap.index')->with('success', 'Event berhasil dibatalkan/dihapus.');
        }

        return redirect()->route('eo.events.index')->with('success', 'Event berhasil dibatalkan/dihapus.');
    }
}
