<?php

namespace App\Services;

use App\Models\Prodi;
use App\Models\Prospek;
use App\Models\ProspekTimeline;
use App\Models\TahunAkademik;
use App\Models\Transaksi;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherUsage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Midtrans\Config;
use Midtrans\Snap;

class MidtransService
{
    /**
     * Konfigurasi Midtrans SDK dengan server key dan environment yang aman.
     */
    public static function configure(): void
    {
        Config::$serverKey = (string) config('services.midtrans.server_key');
        Config::$clientKey = (string) config('services.midtrans.client_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production', false);
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    public const BIAYA_CATALOG = [
        'pendaftaran' => [
            'id'    => 'PMB-PENDAFTARAN',
            'name'  => 'Biaya Pendaftaran PMB UCIC',
            'price' => 300000,
        ],
        'perlengkapan' => [
            'id'    => 'PMB-PERLENGKAPAN',
            'name'  => 'Biaya Perlengkapan Kuliah',
            'price' => 600000,
        ],
        'dpp' => [
            'id'    => 'PMB-DPP',
            'name'  => 'Biaya Dana Pengembangan Pendidikan (DPP)',
            'price' => 500000,
        ],
    ];

    /**
     * Dapatkan opsi periode UKT yang aktif dan memiliki nominal > 0 untuk prospek/prodi ini.
     *
     * @return array<string, array{key: string, label: string, nominal: int}>
     */
    public static function getActiveUktCatalogOptions(?Prospek $prospek = null): array
    {
        $prodi = $prospek?->prodi;
        if (!$prodi) {
            return [];
        }

        $active = [];
        foreach ($prodi->getActiveUktOptions() as $key => $opt) {
            $nom = (int) ($opt['nominal'] ?? 0);
            if ($nom > 0) {
                $active[$key] = [
                    'key'     => (string) $key,
                    'label'   => (string) ($opt['label'] ?? (Prodi::UKT_PERIODS[$key] ?? $key)),
                    'nominal' => $nom,
                ];
            }
        }

        if (empty($active)) {
            $fallbackUkt = 0;
            if (!empty($prodi->ukt)) {
                $fallbackUkt = (int) preg_replace('/[^0-9]/', '', (string) $prodi->ukt);
            } elseif (!empty($prodi->spp)) {
                $fallbackUkt = (int) preg_replace('/[^0-9]/', '', (string) $prodi->spp);
            }
            if ($fallbackUkt > 0) {
                $active['6_bulan'] = [
                    'key'     => '6_bulan',
                    'label'   => Prodi::UKT_PERIODS['6_bulan'] ?? 'Per 6 Bulan (Semester)',
                    'nominal' => $fallbackUkt,
                ];
            }
        }

        return $active;
    }

    /**
     * Ekstrak key periode UKT dari string detail_pembayaran jika tercatat di transaksi.
     */
    public static function extractUktPeriodFromDetail(?Prospek $prospek, string $detail): ?string
    {
        if (empty($detail) || (!str_contains($detail, 'UKT') && !str_contains($detail, 'Kuliah Tunggal'))) {
            return null;
        }

        $options = self::getActiveUktCatalogOptions($prospek);
        foreach ($options as $key => $opt) {
            if (!empty($opt['label']) && str_contains($detail, $opt['label'])) {
                return (string) $key;
            }
        }

        if ($prospek?->prodi) {
            foreach ((array) ($prospek->prodi->ukt_options ?? []) as $key => $opt) {
                $label = $opt['label'] ?? (Prodi::UKT_PERIODS[$key] ?? '');
                if (!empty($label) && str_contains($detail, $label)) {
                    return (string) $key;
                }
            }
        }

        return null;
    }

    /**
     * Dapatkan katalog biaya resmi PMB UCIC, disesuaikan dengan ketentuan Program Studi calon mahasiswa.
     * Komponen biaya berurutan:
     * 1. Biaya pendaftaran (bisa Rp 0, 1x bayar)
     * 2. Biaya perlengkapan (bisa Rp 0, 1x bayar)
     * 3. DPP (bisa Rp 0, 1x bayar)
     * 4. Uang gedung (bisa Rp 0, 1x bayar)
     * 5. UKT (mengikuti opsi periode aktif dari Program Studi)
     *
     * @return array<string, array{id: string, name: string, price: int, period?: string}>
     */
    public static function getBiayaCatalog(?Prospek $prospek = null, ?string $uktPeriod = null): array
    {
        $prodi = $prospek?->prodi ?: ($prospek?->prodi_id ? \App\Models\Prodi::find($prospek->prodi_id) : null);

        $pendaftaranPrice  = ($prodi && array_key_exists('biaya_pendaftaran', $prodi->getAttributes()) && $prodi->biaya_pendaftaran !== null)  ? (int) $prodi->biaya_pendaftaran  : (int) config('services.midtrans.biaya_pendaftaran', 300000);
        $perlengkapanPrice = ($prodi && array_key_exists('biaya_perlengkapan', $prodi->getAttributes()) && $prodi->biaya_perlengkapan !== null) ? (int) $prodi->biaya_perlengkapan : 600000;
        $dppPrice          = ($prodi && array_key_exists('biaya_dpp', $prodi->getAttributes()) && $prodi->biaya_dpp !== null)          ? (int) $prodi->biaya_dpp          : 500000;
        $uangGedungPrice   = ($prodi && array_key_exists('biaya_uang_gedung', $prodi->getAttributes()) && $prodi->biaya_uang_gedung !== null)  ? (int) $prodi->biaya_uang_gedung  : 0;
        $dppSummary        = $prospek ? VoucherDiscountService::getDppSummary($prospek) : null;

        $catalog = [
            'pendaftaran' => [
                'id'    => 'PMB-PENDAFTARAN',
                'name'  => 'Biaya Pendaftaran PMB UCIC',
                'price' => $pendaftaranPrice,
            ],
            'perlengkapan' => [
                'id'    => 'PMB-PERLENGKAPAN',
                'name'  => 'Biaya Perlengkapan Kuliah',
                'price' => $perlengkapanPrice,
            ],
            'dpp' => [
                'id'                        => 'PMB-DPP',
                'name'                      => 'Biaya Dana Pengembangan Pendidikan (DPP)',
                'price'                     => $dppSummary ? (int) $dppSummary['remaining_before_discount'] : $dppPrice,
                'base_price'                => $dppPrice,
                'paid_partial'              => $dppSummary ? (int) $dppSummary['paid_partial'] : 0,
                'remaining_before_discount' => $dppSummary ? (int) $dppSummary['remaining_before_discount'] : $dppPrice,
                'discount_amount'           => $dppSummary ? (int) $dppSummary['discount_amount'] : 0,
                'voucher_code'              => $dppSummary['active_usage']?->voucher_code ?? null,
                'discount_percentage'       => $dppSummary['active_usage']?->discount_percentage ?? null,
            ],
        ];

        if ($uangGedungPrice > 0 || ($prodi && array_key_exists('biaya_uang_gedung', $prodi->getAttributes()))) {
            $catalog['uang_gedung'] = [
                'id'    => 'PMB-GEDUNG',
                'name'  => 'Biaya Uang Gedung',
                'price' => $uangGedungPrice,
            ];
        }

        $activeUkt = self::getActiveUktCatalogOptions($prospek);
        if (!empty($activeUkt)) {
            $chosenUktKey = null;
            if ($uktPeriod && isset($activeUkt[$uktPeriod])) {
                $chosenUktKey = $uktPeriod;
            } else {
                $formPeriod = is_array($prospek?->form_data) ? ($prospek->form_data['ukt_period'] ?? null) : null;
                if ($formPeriod && isset($activeUkt[$formPeriod])) {
                    $chosenUktKey = $formPeriod;
                } elseif (isset($activeUkt['6_bulan'])) {
                    $chosenUktKey = '6_bulan';
                } else {
                    $chosenUktKey = (string) array_key_first($activeUkt);
                }
            }
            $opt = $activeUkt[$chosenUktKey];
            $catalog['ukt'] = [
                'id'     => 'PMB-UKT-' . strtoupper(str_replace('_', '-', $opt['key'])),
                'name'   => 'Biaya UKT (' . $opt['label'] . ')',
                'price'  => (int) $opt['nominal'],
                'period' => $opt['key'],
            ];
        } elseif ($prodi) {
            $catalog['ukt'] = [
                'id'    => 'PMB-UKT',
                'name'  => 'Biaya UKT',
                'price' => 0,
            ];
        }

        return $catalog;
    }

    /**
     * Hitung total biaya dan rincian item secara otoritatif di backend.
     * Mengabaikan nominal yang dikirim dari browser / client untuk mencegah manipulasi.
     *
     * @param array<string|int, mixed> $selectedItems
     * @return array{total: int, items: array<int, array{id: string, name: string, price: int, quantity: int}>, item_keys: array<string>, summary: string}
     */
    public static function calculateItems(array $selectedItems, ?Prospek $prospek = null, ?string $uktPeriod = null): array
    {
        $catalog = self::getBiayaCatalog($prospek, $uktPeriod);
        $validKeys = [];

        foreach ($selectedItems as $key => $val) {
            if (is_int($key) && is_string($val) && isset($catalog[$val])) {
                $validKeys[] = $val;
            } elseif (is_string($key) && isset($catalog[$key]) && filter_var($val, FILTER_VALIDATE_BOOLEAN)) {
                $validKeys[] = $key;
            }
        }

        $validKeys = array_values(array_unique($validKeys));

        $total = 0;
        $items = [];
        $descriptions = [];

        foreach ($validKeys as $key) {
            $itemDef = $catalog[$key];
            $price = (int) $itemDef['price'];
            $total += $price;

            $itemName = $itemDef['name'];
            if ($key === 'dpp' && !empty($itemDef['discount_amount']) && !empty($itemDef['voucher_code'])) {
                $pctStr = \App\Models\Voucher::formatPercentage((float) ($itemDef['discount_percentage'] ?? 0));
                $itemName .= " [Voucher {$itemDef['voucher_code']} -{$pctStr}%]";
            }

            $items[] = [
                'id'       => $itemDef['id'],
                'name'     => $itemName,
                'price'    => $price,
                'quantity' => 1,
            ];
            $descriptions[] = '• ' . $itemName . ' (Rp ' . number_format($price, 0, ',', '.') . ')';
        }

        $hasAllFive = VoucherDiscountService::hasAllComponentsSelected($prospek, $validKeys, $uktPeriod);
        $activeUsage = $hasAllFive ? VoucherDiscountService::getEffectiveDppUsage($prospek) : null;
        if ($activeUsage && (int) $activeUsage->discount_amount > 0) {
            $discountAmount = min($total, (int) $activeUsage->discount_amount);
            $total = max(0, $total - $discountAmount);
            $descriptions[] = '• Potongan Diskon Voucher ' . $activeUsage->voucher_code . ' (-Rp ' . number_format($discountAmount, 0, ',', '.') . ')';
        }

        return [
            'total'        => $total,
            'items'        => $items,
            'item_keys'    => $validKeys,
            'summary'      => implode("\n", $descriptions),
        ];
    }

    /**
     * Hitung status keterbukaan berurutan (sequential gate) tiap komponen biaya PMB:
     * 1 & 2. Biaya Pendaftaran & Biaya Perlengkapan (bisa dibayar 1 dulu atau bersamaan)
     * 3. DPP (terbuka setelah Biaya Pendaftaran & Biaya Perlengkapan lunas atau Rp 0)
     * 4. Uang Gedung (terbuka setelah DPP lunas atau Rp 0)
     * 5. UKT (terbuka setelah Uang Gedung lunas, atau langsung setelah DPP jika Uang Gedung Rp 0)
     *
     * @return array{
     *     catalog: array<string, mixed>,
     *     paid: array<string, bool>,
     *     unlocked: array<string, bool>,
     *     lock_reasons: array<string, ?string>
     * }
     */
    public static function getSequentialGateState(?Prospek $prospek = null, ?string $uktPeriod = null, array $currentlySelected = []): array
    {
        $catalog = self::getBiayaCatalog($prospek, $uktPeriod);
        $paid = self::resolvePaidItems($prospek);
        $waiting = self::resolveWaitingVerificationItems($prospek);

        $pricePendaftaran  = (int) ($catalog['pendaftaran']['price'] ?? 0);
        $pricePerlengkapan = (int) ($catalog['perlengkapan']['price'] ?? 0);
        $priceDpp          = (int) ($catalog['dpp']['base_price'] ?? $catalog['dpp']['price'] ?? 0);
        $priceUangGedung   = (int) ($catalog['uang_gedung']['price'] ?? 0);

        $donePendaftaran  = !empty($paid['pendaftaran']) || !empty($waiting['pendaftaran']) || $pricePendaftaran <= 0 || in_array('pendaftaran', $currentlySelected, true);
        $donePerlengkapan = $donePendaftaran && (!empty($paid['perlengkapan']) || !empty($waiting['perlengkapan']) || $pricePerlengkapan <= 0 || in_array('perlengkapan', $currentlySelected, true));
        $doneStage1       = $donePendaftaran && $donePerlengkapan;
        $doneDpp          = $doneStage1 && (!empty($paid['dpp']) || !empty($waiting['dpp']) || $priceDpp <= 0 || in_array('dpp', $currentlySelected, true));
        $doneUangGedung   = $doneDpp && (!empty($paid['uang_gedung']) || !empty($waiting['uang_gedung']) || $priceUangGedung <= 0 || in_array('uang_gedung', $currentlySelected, true));

        $unlocked = [
            'pendaftaran'  => true,
            'perlengkapan' => $donePendaftaran,
            'dpp'          => $doneStage1,
            'uang_gedung'  => $doneDpp,
            'ukt'          => $doneUangGedung,
        ];

        $lockReasons = [
            'pendaftaran'  => null,
            'perlengkapan' => $unlocked['perlengkapan'] ? null : 'Harap selesaikan atau pilih Biaya Pendaftaran terlebih dahulu sebelum membayar Biaya Perlengkapan.',
            'dpp'          => $unlocked['dpp'] ? null : 'Harap selesaikan atau pilih Biaya Pendaftaran & Perlengkapan terlebih dahulu sebelum membayar DPP.',
            'uang_gedung'  => $unlocked['uang_gedung'] ? null : 'Harap selesaikan atau pilih DPP terlebih dahulu sebelum membayar Uang Gedung.',
            'ukt'          => $unlocked['ukt'] ? null : 'Harap selesaikan atau pilih komponen sebelumnya terlebih dahulu sebelum membayar UKT.',
        ];

        return [
            'catalog'              => $catalog,
            'paid'                 => $paid,
            'waiting_verification' => $waiting,
            'unlocked'             => $unlocked,
            'lock_reasons'         => $lockReasons,
        ];
    }

    /**
     * Tentukan item awal yang tercentang dari transaksi yang tersimpan.
     * Prioritas: baca identitas komponen dari kolom JSON `selected_items`.
     * Fallback kompatibilitas hanya untuk transaksi historis lama yang belum memiliki `selected_items`.
     *
     * @return array<string, bool>
     */
    public static function resolveInitialItems(Transaksi $transaksi): array
    {
        if (is_array($transaksi->selected_items) && !empty($transaksi->selected_items)) {
            $keys = $transaksi->selected_items;
            return [
                'perlengkapan' => in_array('perlengkapan', $keys, true),
                'pendaftaran'  => in_array('pendaftaran', $keys, true),
                'dpp'          => in_array('dpp', $keys, true),
                'uang_gedung'  => in_array('uang_gedung', $keys, true),
                'ukt'          => in_array('ukt', $keys, true),
            ];
        }

        $detail = (string) $transaksi->detail_pembayaran;
        $nominal = (int) round($transaksi->nominal);

        $hasPerlengkapan = str_contains($detail, 'Perlengkapan');
        $hasPendaftaran = str_contains($detail, 'Pendaftaran') || str_contains($detail, 'Formulir');
        $hasDpp = str_contains($detail, 'DPP') || str_contains($detail, 'Pengembangan Pendidikan');
        $hasUangGedung = str_contains($detail, 'Gedung');
        $hasUkt = str_contains($detail, 'UKT') || str_contains($detail, 'Kuliah Tunggal');

        if ($hasPerlengkapan || $hasPendaftaran || $hasDpp || $hasUangGedung || $hasUkt) {
            return [
                'perlengkapan' => $hasPerlengkapan,
                'pendaftaran'  => $hasPendaftaran,
                'dpp'          => $hasDpp,
                'uang_gedung'  => $hasUangGedung,
                'ukt'          => $hasUkt,
            ];
        }

        // Cocokkan nominal dengan harga prodi aktual bila tersedia
        $prospek = $transaksi->relationLoaded('prospek') ? $transaksi->prospek : $transaksi->prospek()->with('prodi')->first();
        if ($prospek?->prodi && $nominal > 0) {
            $catalog = self::getBiayaCatalog($prospek);
            $matched = [
                'perlengkapan' => false,
                'pendaftaran'  => false,
                'dpp'          => false,
                'uang_gedung'  => false,
                'ukt'          => false,
            ];
            foreach (['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'] as $key) {
                $catPrice = (int) ($catalog[$key]['price'] ?? -1);
                $basePrice = (int) ($catalog[$key]['base_price'] ?? -1);
                if (isset($catalog[$key]) && ($catPrice === $nominal || ($basePrice > 0 && $basePrice === $nominal))) {
                    $matched[$key] = true;
                    return $matched;
                }
            }
        }

        if ($nominal === 500000) {
            return ['perlengkapan' => false, 'pendaftaran' => false, 'dpp' => true, 'uang_gedung' => false, 'ukt' => false];
        }
        if ($nominal === 800000) {
            return ['perlengkapan' => false, 'pendaftaran' => true, 'dpp' => true, 'uang_gedung' => false, 'ukt' => false];
        }
        if ($nominal === 600000) {
            return ['perlengkapan' => true, 'pendaftaran' => false, 'dpp' => false, 'uang_gedung' => false, 'ukt' => false];
        }
        if ($nominal === 900000) {
            return ['perlengkapan' => true, 'pendaftaran' => true, 'dpp' => false, 'uang_gedung' => false, 'ukt' => false];
        }
        if ($nominal === 1100000) {
            return ['perlengkapan' => true, 'pendaftaran' => false, 'dpp' => true, 'uang_gedung' => false, 'ukt' => false];
        }
        if ($nominal === 1400000) {
            return ['perlengkapan' => true, 'pendaftaran' => true, 'dpp' => true, 'uang_gedung' => false, 'ukt' => false];
        }

        // Default: jika nominal <= 350000 (biaya pendaftaran standar)
        if ($nominal <= 350000 && $nominal > 0) {
            return ['perlengkapan' => false, 'pendaftaran' => true, 'dpp' => false, 'uang_gedung' => false, 'ukt' => false];
        }

        return ['perlengkapan' => false, 'pendaftaran' => false, 'dpp' => false, 'uang_gedung' => false, 'ukt' => false];
    }

    /**
     * Tentukan item-item pendaftaran mana saja yang sudah lunas/terverifikasi untuk prospek ini.
     *
     * @return array{perlengkapan: bool, pendaftaran: bool, dpp: bool, uang_gedung: bool, ukt: bool}
     */
    /**
     * Cek komponen biaya mana saja yang sedang berada pada status menunggu verifikasi CS/HM.
     *
     * @return array<string, bool>
     */
    public static function resolveWaitingVerificationItems(?Prospek $prospek): array
    {
        $waiting = [
            'perlengkapan' => false,
            'pendaftaran'  => false,
            'dpp'          => false,
            'uang_gedung'  => false,
            'ukt'          => false,
        ];

        if (!$prospek) {
            return $waiting;
        }

        $waitingTrxs = $prospek->transaksis()
            ->where('payment_status', Transaksi::STATUS_WAITING_VERIFICATION)
            ->get();

        foreach ($waitingTrxs as $wt) {
            $itemsInTrx = self::resolveInitialItems($wt);
            foreach (['perlengkapan', 'pendaftaran', 'dpp', 'uang_gedung', 'ukt'] as $key) {
                if (!empty($itemsInTrx[$key])) {
                    $waiting[$key] = true;
                }
            }
        }

        return $waiting;
    }

    /**
     * Tutup otomatis transaksi pending (belum dibayar) lain milik prospek yang komponennya sudah lunas
     * atau sedang menunggu verifikasi pada transaksi lain agar riwayat pembayaran tidak menumpuk/dobel.
     */
    public static function closeSupersededPendingTransactions(Transaksi $verifiedTrx): void
    {
        $prospek = $verifiedTrx->prospek?->fresh('transaksis');
        if (!$prospek) {
            return;
        }

        self::reconcileSupersededPendingForProspek($prospek, $verifiedTrx->id, $verifiedTrx->order_id);
    }

    /**
     * Rekonsiliasi dan tutup transaksi pending (belum dibayar) milik prospek apabila seluruh komponennya
     * sudah berstatus lunas (verified) pada transaksi lain.
     */
    public static function reconcileSupersededPendingForProspek(?Prospek $prospek, ?int $excludeTrxId = null, ?string $refOrderId = null): void
    {
        if (!$prospek) {
            return;
        }

        $prospek->load('transaksis');
        $paidItems = self::resolvePaidItems($prospek);
        $waitingItems = self::resolveWaitingVerificationItems($prospek);

        $pendingOthers = $prospek->transaksis()
            ->when($excludeTrxId, fn($q) => $q->where('id', '!=', $excludeTrxId))
            ->where('payment_status', Transaksi::STATUS_PENDING)
            ->get();

        foreach ($pendingOthers as $pendingTrx) {
            $items = array_keys(array_filter(self::resolveInitialItems($pendingTrx)));
            if (empty($items)) {
                continue;
            }

            $allCoveredByPaid = collect($items)->every(fn($k) => !empty($paidItems[$k]));
            $allCoveredByWaiting = collect($items)->every(fn($k) => !empty($paidItems[$k]) || !empty($waitingItems[$k]));

            if ($allCoveredByPaid || $allCoveredByWaiting) {
                $reason = $allCoveredByPaid
                    ? ('Otomatis ditutup karena komponen biaya sudah lunas pada transaksi' . ($refOrderId ? " {$refOrderId}." : ' lain.'))
                    : 'Otomatis ditutup karena komponen biaya sedang menunggu verifikasi pada transaksi lain.';

                $pendingTrx->update([
                    'payment_status'   => Transaksi::STATUS_REJECTED,
                    'rejected_at'      => now(),
                    'rejection_reason' => $reason,
                ]);
            }
        }
    }

    public static function resolvePaidItems(?Prospek $prospek): array
    {
        $paid = [
            'perlengkapan' => false,
            'pendaftaran'  => false,
            'dpp'          => false,
            'uang_gedung'  => false,
            'ukt'          => false,
        ];

        if (!$prospek) {
            return $paid;
        }

        $catalog = self::getBiayaCatalog($prospek);
        $pendaftaranPrice = (int) ($catalog['pendaftaran']['price'] ?? 300000);

        // Cek semua transaksi yang sudah terverifikasi (lunas)
        $verifiedTransaksis = $prospek->transaksis()
            ->whereIn('payment_status', [
                Transaksi::STATUS_VERIFIED,
                'Paid', 'paid', 'verified', 'settlement', 'capture', 'success'
            ])
            ->get();

        foreach ($verifiedTransaksis as $vt) {
            $itemsInTrx = self::resolveInitialItems($vt);
            foreach (['perlengkapan', 'pendaftaran', 'uang_gedung', 'ukt'] as $key) {
                if (!empty($itemsInTrx[$key])) {
                    $paid[$key] = true;
                }
            }

            // Hanya tandai UKT lunas jika transaksi memang untuk UKT, atau kategori Pelunasan lama yang benar-benar menutup sisa tagihan
            if ($vt->jenis === 'UKT' && empty($vt->selected_items)) {
                $paid['ukt'] = true;
            } elseif (empty($vt->selected_items) && in_array($vt->kategori, Transaksi::getCategoryAliases(Transaksi::KATEGORI_PELUNASAN), true)) {
                $uktPrice = (int) ($catalog['ukt']['price'] ?? 0);
                if ($uktPrice <= 0 || (int) round((float) $vt->nominal) >= $uktPrice || self::calculateRemainingPelunasan($prospek) <= 0) {
                    $paid['ukt'] = true;
                }
            }

            // Fallback untuk transaksi lama pendaftaran/beli formulir tanpa detail
            if (empty($vt->detail_pembayaran) && in_array($vt->jenis, ['Beli Formulir', 'Pendaftaran', 'Biaya Pendaftaran']) && (int) $vt->nominal <= max(350000, $pendaftaranPrice)) {
                $paid['pendaftaran'] = true;
            }
        }

        // DPP memperhitungkan pembayaran sebagian serta potongan voucher yang aktif/terpakai
        $dppSummary = VoucherDiscountService::getDppSummary($prospek);
        if (($dppSummary['base_price'] ?? 0) > 0) {
            $paid['dpp'] = (bool) $dppSummary['is_paid'];
        }

        return $paid;
    }

    /**
     * Periksa apakah seluruh kewajiban pembayaran PMB untuk prospek ini sudah benar-benar lunas.
     */
    public static function areAllObligationsPaid(?Prospek $prospek): bool
    {
        if (!$prospek) {
            return false;
        }

        $catalog = self::getBiayaCatalog($prospek);
        $paidItems = self::resolvePaidItems($prospek);

        $allComponentsPaid = collect(['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'])->every(function ($comp) use ($catalog, $paidItems) {
            if (!empty($paidItems[$comp])) {
                return true;
            }
            $price = ($comp === 'dpp')
                ? (int) ($catalog['dpp']['base_price'] ?? ($catalog['dpp']['price'] ?? 0))
                : (int) ($catalog[$comp]['price'] ?? 0);
            return $price <= 0;
        });

        if ($allComponentsPaid) {
            return true;
        }

        // Fallback untuk alur pelunasan legacy: harus ada transaksi Pelunasan terverifikasi dan sisa tagihan <= 0
        $pelunasanAliases = Transaksi::getCategoryAliases(Transaksi::KATEGORI_PELUNASAN);
        $hasVerifiedPelunasan = $prospek->transaksis()
            ->whereIn('payment_status', VoucherDiscountService::VERIFIED_STATUSES)
            ->where(function ($q) use ($pelunasanAliases) {
                $q->whereIn('kategori', $pelunasanAliases)->orWhereIn('jenis', $pelunasanAliases);
            })
            ->exists();

        return $hasVerifiedPelunasan && self::calculateRemainingPelunasan($prospek) <= 0;
    }

    /**
     * Susun rincian item_details Snap berdasarkan rincian biaya aktual transaksi.
     * Memastikan sum(price * quantity) === gross_amount sesuai spesifikasi Midtrans API.
     *
     * @return array<int, array{id: string, name: string, price: int, quantity: int}>
     */
    public function resolveItemDetailsForTransaksi(Transaksi $transaksi): array
    {
        $prospek = $transaksi->relationLoaded('prospek') ? $transaksi->prospek : $transaksi->prospek()->with('prodi')->first();
        $detail = (string) $transaksi->detail_pembayaran;
        $extractedUktPeriod = self::extractUktPeriodFromDetail($prospek, $detail);
        $catalog = self::getBiayaCatalog($prospek, $extractedUktPeriod);
        $grossAmount = (int) round($transaksi->nominal);

        $selected = [];
        if (is_array($transaksi->selected_items) && !empty($transaksi->selected_items)) {
            $selected = array_values(array_intersect(
                ['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'],
                $transaksi->selected_items
            ));
        } else {
            if (str_contains($detail, 'Pendaftaran') || str_contains($detail, 'Formulir')) {
                $selected[] = 'pendaftaran';
            }
            if (str_contains($detail, 'Perlengkapan')) {
                $selected[] = 'perlengkapan';
            }
            if (str_contains($detail, 'DPP') || str_contains($detail, 'Pengembangan Pendidikan')) {
                $selected[] = 'dpp';
            }
            if (str_contains($detail, 'Gedung')) {
                $selected[] = 'uang_gedung';
            }
            if (str_contains($detail, 'UKT') || str_contains($detail, 'Kuliah Tunggal')) {
                $selected[] = 'ukt';
            }
        }

        if (empty($selected) && $prospek?->prodi && $grossAmount > 0) {
            foreach (['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'] as $key) {
                if (isset($catalog[$key]) && (int) $catalog[$key]['price'] === $grossAmount) {
                    $selected = [$key];
                    break;
                }
            }
        }

        if (empty($selected)) {
            if ($grossAmount === 500000) {
                $selected = ['dpp'];
            } elseif ($grossAmount === 800000) {
                $selected = ['pendaftaran', 'dpp'];
            } elseif ($grossAmount === 600000) {
                $selected = ['perlengkapan'];
            } elseif ($grossAmount === 900000) {
                $selected = ['perlengkapan', 'pendaftaran'];
            } elseif ($grossAmount === 1100000) {
                $selected = ['perlengkapan', 'dpp'];
            } elseif ($grossAmount === 1400000) {
                $selected = ['perlengkapan', 'pendaftaran', 'dpp'];
            } elseif ($grossAmount === 300000) {
                $selected = ['pendaftaran'];
            }
        }

        $trxVoucherUsage = $transaksi->relationLoaded('voucherUsage')
            ? $transaksi->voucherUsage
            : $transaksi->voucherUsage()->first();

        $items = [];
        $sum = 0;
        foreach ($selected as $key) {
            if (isset($catalog[$key])) {
                $def = $catalog[$key];
                $price = (int) $def['price'];
                $name = $def['name'];

                if ($key === 'dpp') {
                    if ($trxVoucherUsage) {
                        $price = (int) $trxVoucherUsage->dpp_after_discount;
                        $pctStr = \App\Models\Voucher::formatPercentage((float) $trxVoucherUsage->discount_percentage);
                        $name .= " [Voucher {$trxVoucherUsage->voucher_code} -{$pctStr}%]";
                    } elseif ($price <= 0 && !empty($def['base_price'])) {
                        $price = (int) $def['base_price'];
                    }
                }

                if ($price <= 0) {
                    continue;
                }
                $items[] = [
                    'id'       => $def['id'],
                    'name'     => $name,
                    'price'    => $price,
                    'quantity' => 1,
                ];
                $sum += $price;
            }
        }

        if (!empty($items) && $sum === $grossAmount) {
            return $items;
        }

        // Fallback sesuai kategori jika custom nominal
        $itemTitle = match ($transaksi->kategori) {
            Transaksi::KATEGORI_DP => 'Down Payment (DP) PMB UCIC',
            Transaksi::KATEGORI_PELUNASAN => 'Pelunasan Biaya Kuliah PMB UCIC',
            default => 'Biaya Pendaftaran PMB UCIC',
        };
        $itemId = match ($transaksi->kategori) {
            Transaksi::KATEGORI_DP => 'PMB-DP',
            Transaksi::KATEGORI_PELUNASAN => 'PMB-PELUNASAN',
            default => 'PMB-FORMULIR',
        };

        return [
            [
                'id'       => $itemId,
                'name'     => $itemTitle,
                'price'    => $grossAmount,
                'quantity' => 1,
            ],
        ];
    }

    /**
     * Ambil nominal resmi biaya pendaftaran PMB UCIC (default Rp 300.000).
     */
    public static function getBiayaPendaftaran(): int
    {
        return (int) config('services.midtrans.biaya_pendaftaran', 300000);
    }

    /**
     * Ambil nominal resmi Down Payment (DP) PMB UCIC (default Rp 500.000).
     */
    public static function getBiayaDP(): int
    {
        return (int) config('services.midtrans.biaya_dp', 500000);
    }

    /**
     * Dapatkan total tagihan pendaftaran & kuliah calon mahasiswa.
     * Menggunakan komponen biaya aktual dari Program Studi pilihan:
     * Total Tagihan = (Biaya Pendaftaran + Perlengkapan + DPP + Uang Gedung) + UKT Semester
     */
    public static function getTotalTagihan(Prospek $prospek): int
    {
        $dppDiscount = VoucherDiscountService::getActiveOrUsedDiscountAmount($prospek);

        if ($prospek->prodi) {
            $prodi = $prospek->prodi;
            $oneTime = $prodi->getTotalOneTimeBiaya();

            $semUkt = 0;
            $uktOptions = $prodi->ukt_options ?? [];
            $chosenPeriod = is_array($prospek->form_data) ? ($prospek->form_data['ukt_period'] ?? null) : null;

            if ($chosenPeriod && !empty($uktOptions[$chosenPeriod]['is_active']) && (int) ($uktOptions[$chosenPeriod]['nominal'] ?? 0) > 0) {
                $semUkt = (int) $uktOptions[$chosenPeriod]['nominal'];
            } elseif (!empty($uktOptions['6_bulan']['is_active']) && (int) ($uktOptions['6_bulan']['nominal'] ?? 0) > 0) {
                $semUkt = (int) $uktOptions['6_bulan']['nominal'];
            } else {
                foreach ($prodi->getActiveUktOptions() as $opt) {
                    if ((int) ($opt['nominal'] ?? 0) > 0) {
                        $semUkt = (int) $opt['nominal'];
                        break;
                    }
                }
            }

            if ($semUkt <= 0 && !empty($uktOptions['6_bulan']['nominal'])) {
                $semUkt = (int) $uktOptions['6_bulan']['nominal'];
            }
            if ($semUkt <= 0 && !empty($prodi->ukt)) {
                $semUkt = (int) preg_replace('/[^0-9]/', '', (string) $prodi->ukt);
            }
            if ($semUkt <= 0 && !empty($prodi->spp)) {
                $semUkt = (int) preg_replace('/[^0-9]/', '', (string) $prodi->spp);
            }
            if ($semUkt <= 0) {
                $semUkt = 4000000;
            }

            return max(0, ($oneTime + $semUkt) - $dppDiscount);
        }

        return max(0, (int) config('services.midtrans.total_tagihan_standar', 5000000) - $dppDiscount);
    }

    /**
     * Hitung sisa tagihan untuk pembayaran Pelunasan:
     * Formula: Total Tagihan - Seluruh Pembayaran yang Terverifikasi.
     *
     * Pastikan:
     * - Pembayaran pending TIDAK mengurangi sisa tagihan.
     * - Pembayaran gagal / ditolak TIDAK mengurangi sisa tagihan.
     * - Pembayaran yang sudah diverifikasi TIDAK dihitung dua kali.
     * - Tidak boleh menghasilkan nominal negatif.
     */
    public static function calculateRemainingPelunasan(Prospek $prospek): int
    {
        $totalTagihan = self::getTotalTagihan($prospek);

        // Hanya transaksi yang berstatus VERIFIED yang mengurangi sisa tagihan
        // Kecualikan transaksi pelunasan yang sudah verified itu sendiri saat menghitung sisa tagihan
        $totalVerified = (int) $prospek->transaksis()
            ->where('payment_status', Transaksi::STATUS_VERIFIED)
            ->where('kategori', '!=', Transaksi::KATEGORI_PELUNASAN)
            ->sum('nominal');

        $remaining = $totalTagihan - $totalVerified;
        return max(0, $remaining);
    }

    /**
     * Periksa status pembayaran suatu kategori secara independen untuk seorang calon mahasiswa.
     *
     * @return array{
     *     category: string,
     *     status: string, // 'LUNAS' | 'MENUNGGU PEMBAYARAN' | 'GAGAL / EXPIRED' | 'BELUM DIBAYAR'
     *     status_code: string, // 'verified' | 'pending' | 'failed' | 'unpaid'
     *     nominal: int,
     *     nominal_formatted: string,
     *     can_pay: bool,
     *     transaksi: ?Transaksi
     * }
     */
    public static function getCategoryPaymentStatus(Prospek $prospek, string $category): array
    {
        $normalized = Transaksi::normalizeCategory($category);
        $aliases = Transaksi::getCategoryAliases($normalized);

        // Khusus Kategori Biaya Pendaftaran: Dinamis berdasarkan komponen biaya 1x bayar prodi pilihan
        // dikurangi total pembayaran komponen yang sudah berhasil dibayar dan diverifikasi.
        if ($normalized === Transaksi::KATEGORI_PENDAFTARAN) {
            $catalog = self::getBiayaCatalog($prospek);
            $paidItems = self::resolvePaidItems($prospek);

            $totalKewajiban = 0;
            $totalSudahDibayar = 0;
            foreach (['perlengkapan', 'pendaftaran', 'dpp', 'uang_gedung'] as $compKey) {
                if (!isset($catalog[$compKey])) {
                    continue;
                }
                if ($compKey === 'dpp') {
                    $baseDpp = (int) ($catalog['dpp']['base_price'] ?? $catalog['dpp']['price']);
                    $discDpp = (int) ($catalog['dpp']['discount_amount'] ?? 0);
                    $effectiveDpp = max(0, $baseDpp - $discDpp);
                    $totalKewajiban += $effectiveDpp;
                    if (!empty($paidItems['dpp'])) {
                        $totalSudahDibayar += $effectiveDpp;
                    } else {
                        $totalSudahDibayar += min($effectiveDpp, (int) ($catalog['dpp']['paid_partial'] ?? 0));
                    }
                    continue;
                }
                $price = (int) $catalog[$compKey]['price'];
                $totalKewajiban += $price;
                if (!empty($paidItems[$compKey])) {
                    $totalSudahDibayar += $price;
                }
            }

            // Sisa Tagihan = Total Seluruh Biaya 1x Bayar Prodi - Total Pembayaran Berhasil
            $sisaTagihan = max(0, $totalKewajiban - $totalSudahDibayar);
            $isAllPaid = ($sisaTagihan === 0);

            $verifiedTrx = $prospek->transaksis()
                ->where('payment_status', Transaksi::STATUS_VERIFIED)
                ->where(function ($q) use ($aliases) {
                    $q->whereIn('kategori', $aliases)->orWhereIn('jenis', $aliases);
                })
                ->latest('id')
                ->first();

            $pendingTrx = $prospek->transaksis()
                ->where('payment_status', Transaksi::STATUS_PENDING)
                ->where(function ($q) use ($aliases) {
                    $q->whereIn('kategori', $aliases)->orWhereIn('jenis', $aliases);
                })
                ->latest('id')
                ->first();

            return [
                'category'          => $normalized,
                'status'            => $isAllPaid ? 'LUNAS' : 'BELUM LUNAS',
                'status_code'       => $isAllPaid ? 'verified' : ($pendingTrx ? 'pending' : 'unpaid'),
                'nominal'           => $sisaTagihan,
                'nominal_formatted' => 'Rp ' . number_format($sisaTagihan, 0, ',', '.'),
                'total_tagihan'     => $totalKewajiban,
                'sudah_dibayar'     => $totalSudahDibayar,
                'sisa_tagihan'      => $sisaTagihan,
                'can_pay'           => !$isAllPaid,
                'transaksi'         => $pendingTrx ?: $verifiedTrx,
            ];
        }

        // 1. Cek apakah sudah ada transaksi yang terverifikasi (LUNAS)
        $verifiedTrx = $prospek->transaksis()
            ->where('payment_status', Transaksi::STATUS_VERIFIED)
            ->where(function ($q) use ($aliases) {
                $q->whereIn('kategori', $aliases)->orWhereIn('jenis', $aliases);
            })
            ->latest('id')
            ->first();

        if ($verifiedTrx) {
            $nominal = (int) $verifiedTrx->nominal;
            return [
                'category'          => $normalized,
                'status'            => 'LUNAS',
                'status_code'       => 'verified',
                'nominal'           => $nominal,
                'nominal_formatted' => 'Rp ' . number_format($nominal, 0, ',', '.'),
                'can_pay'           => false,
                'transaksi'         => $verifiedTrx,
            ];
        }

        // 2. Cek apakah ada transaksi pending yang aktif
        $pendingTrx = $prospek->transaksis()
            ->where('payment_status', Transaksi::STATUS_PENDING)
            ->where(function ($q) use ($aliases) {
                $q->whereIn('kategori', $aliases)->orWhereIn('jenis', $aliases);
            })
            ->latest('id')
            ->first();

        if ($pendingTrx) {
            $nominal = (int) $pendingTrx->nominal;
            return [
                'category'          => $normalized,
                'status'            => 'MENUNGGU PEMBAYARAN',
                'status_code'       => 'pending',
                'nominal'           => $nominal,
                'nominal_formatted' => 'Rp ' . number_format($nominal, 0, ',', '.'),
                'can_pay'           => false,
                'transaksi'         => $pendingTrx,
            ];
        }

        // 3. Tentukan nominal untuk kategori ini
        $nominal = match ($normalized) {
            Transaksi::KATEGORI_DP => self::getBiayaDP(),
            Transaksi::KATEGORI_PELUNASAN => self::calculateRemainingPelunasan($prospek),
            default => self::getBiayaPendaftaran(),
        };

        // 4. Cek apakah transaksi terakhir ditolak / expired
        $rejectedTrx = $prospek->transaksis()
            ->where('payment_status', Transaksi::STATUS_REJECTED)
            ->where(function ($q) use ($aliases) {
                $q->whereIn('kategori', $aliases)->orWhereIn('jenis', $aliases);
            })
            ->latest('id')
            ->first();

        if ($rejectedTrx) {
            return [
                'category'          => $normalized,
                'status'            => 'GAGAL / EXPIRED',
                'status_code'       => 'failed',
                'nominal'           => $nominal,
                'nominal_formatted' => 'Rp ' . number_format($nominal, 0, ',', '.'),
                'can_pay'           => true,
                'transaksi'         => $rejectedTrx,
            ];
        }

        // 5. Belum pernah dibayar
        $canPay = ($normalized === Transaksi::KATEGORI_PELUNASAN) ? ($nominal > 0) : true;
        return [
            'category'          => $normalized,
            'status'            => 'BELUM DIBAYAR',
            'status_code'       => 'unpaid',
            'nominal'           => $nominal,
            'nominal_formatted' => 'Rp ' . number_format($nominal, 0, ',', '.'),
            'can_pay'           => $canPay,
            'transaksi'         => null,
        ];
    }

    /**
     * Dapatkan ringkasan status 3 kategori pembayaran (DP, Pendaftaran, Pelunasan).
     */
    public static function getAllCategoriesStatus(Prospek $prospek): array
    {
        return [
            Transaksi::KATEGORI_PENDAFTARAN => self::getCategoryPaymentStatus($prospek, Transaksi::KATEGORI_PENDAFTARAN),
            Transaksi::KATEGORI_DP          => self::getCategoryPaymentStatus($prospek, Transaksi::KATEGORI_DP),
            Transaksi::KATEGORI_PELUNASAN   => self::getCategoryPaymentStatus($prospek, Transaksi::KATEGORI_PELUNASAN),
        ];
    }

    /**
     * Buat atau ambil tagihan pembayaran kategori PMB secara aman, terverifikasi backend, dan anti race-condition.
     * SETIAP KATEGORI PEMBAYARAN HANYA BOLEH DIBAYAR SATU KALI.
     */
    public function createCategoryTransaksi(
        Prospek $prospek,
        string $category = Transaksi::KATEGORI_PENDAFTARAN,
        ?User $user = null,
        bool $forceNew = false,
        array $selectedItemKeys = [],
        string $paymentMethod = 'MIDTRANS',
        ?string $uktPeriod = null
    ): Transaksi {
        $normalizedCategory = Transaksi::normalizeCategory($category);
        $aliases = Transaksi::getCategoryAliases($normalizedCategory);
        $savedCategory = ($category === Transaksi::KATEGORI_DP_DAFTAR) ? Transaksi::KATEGORI_DP_DAFTAR : $normalizedCategory;

        return DB::transaction(function () use ($prospek, $normalizedCategory, $savedCategory, $aliases, $user, $forceNew, $selectedItemKeys, $paymentMethod, $uktPeriod) {
            // Row-level lock untuk prospek guna mencegah 2 request checkout bersamaan (Scenario 20)
            $lockedProspek = Prospek::with('prodi')->where('id', $prospek->id)->lockForUpdate()->first();
            if (!$lockedProspek) {
                $lockedProspek = $prospek;
                $lockedProspek->loadMissing('prodi');
            }

            if ($uktPeriod && in_array('ukt', $selectedItemKeys, true)) {
                $activeUktOpts = self::getActiveUktCatalogOptions($lockedProspek);
                if (isset($activeUktOpts[$uktPeriod])) {
                    $fd = is_array($lockedProspek->form_data) ? $lockedProspek->form_data : [];
                    if (($fd['ukt_period'] ?? null) !== $uktPeriod) {
                        $fd['ukt_period'] = $uktPeriod;
                        $lockedProspek->form_data = $fd;
                        $lockedProspek->save();
                    }
                }
            }

            $catalog = self::getBiayaCatalog($lockedProspek, $uktPeriod);

            // 1. Cek apakah komponen/kategori sudah pernah lunas
            if ($normalizedCategory === Transaksi::KATEGORI_PENDAFTARAN) {
                $paidItems = self::resolvePaidItems($lockedProspek);
                if (!empty($selectedItemKeys)) {
                    $unpaidKeys = array_values(array_filter(
                        $selectedItemKeys,
                        fn($k) => empty($paidItems[$k])
                    ));
                    if (empty($unpaidKeys)) {
                        throw new InvalidArgumentException("Seluruh komponen pembayaran yang dipilih sudah lunas.");
                    }
                    $selectedItemKeys = $unpaidKeys;

                    $waitingItems = self::resolveWaitingVerificationItems($lockedProspek);
                    foreach ($selectedItemKeys as $reqKey) {
                        if (!empty($waitingItems[$reqKey])) {
                            throw new InvalidArgumentException("Komponen biaya '{$reqKey}' sedang menunggu verifikasi dan tidak dapat dibayar ulang.");
                        }
                    }

                    $gate = self::getSequentialGateState($lockedProspek, $uktPeriod, $selectedItemKeys);
                    foreach ($selectedItemKeys as $reqKey) {
                        if (empty($gate['unlocked'][$reqKey])) {
                            throw new InvalidArgumentException($gate['lock_reasons'][$reqKey] ?? "Komponen pembayaran '{$reqKey}' belum dapat dibayar.");
                        }
                    }
                    $hasAllFive = VoucherDiscountService::hasAllComponentsSelected($lockedProspek, $selectedItemKeys, $uktPeriod);
                    if ($hasAllFive) {
                        VoucherDiscountService::validateActiveAppliedVoucherForCheckout($lockedProspek);
                        $catalog = self::getBiayaCatalog($lockedProspek, $uktPeriod);
                    }
                } else {
                    $payableKeys = array_keys(array_filter(
                        $catalog,
                        fn($def, $k) => in_array($k, ['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung'], true) && (int) ($def['price'] ?? 0) > 0,
                        ARRAY_FILTER_USE_BOTH
                    ));
                    $allPaid = empty($payableKeys) || collect($payableKeys)->every(fn($k) => !empty($paidItems[$k]));
                    if ($allPaid) {
                        throw new InvalidArgumentException("Seluruh komponen Biaya Pendaftaran untuk calon mahasiswa '{$lockedProspek->name}' sudah lunas.");
                    }
                }
            } else {
                $existingVerified = $lockedProspek->transaksis()
                    ->where('payment_status', Transaksi::STATUS_VERIFIED)
                    ->where(function ($q) use ($aliases) {
                        $q->whereIn('kategori', $aliases)->orWhereIn('jenis', $aliases);
                    })
                    ->lockForUpdate()
                    ->first();

                if ($existingVerified) {
                    throw new InvalidArgumentException("Pembayaran kategori {$normalizedCategory} untuk calon mahasiswa '{$lockedProspek->name}' sudah lunas dan terverifikasi sah.");
                }
            }

            // 2. Cek apakah ada tagihan pending yang sedang aktif dengan rincian yang sama
            $existingPending = $lockedProspek->transaksis()
                ->where('payment_status', Transaksi::STATUS_PENDING)
                ->where(function ($q) use ($aliases) {
                    $q->whereIn('kategori', $aliases)->orWhereIn('jenis', $aliases);
                })
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($existingPending && !$forceNew) {
                if ($normalizedCategory === Transaksi::KATEGORI_PENDAFTARAN && !empty($selectedItemKeys)) {
                    $pendingItems = self::resolveInitialItems($existingPending);
                    $pendingKeys = array_keys(array_filter($pendingItems));
                    sort($pendingKeys);
                    $reqKeys = $selectedItemKeys;
                    sort($reqKeys);
                    $expectedCalc = self::calculateItems($selectedItemKeys, $lockedProspek, $uktPeriod);

                    if ($pendingKeys === $reqKeys
                        && (int) round($existingPending->nominal) === (int) $expectedCalc['total']
                        && (string) $existingPending->detail_pembayaran === $expectedCalc['summary']
                        && $existingPending->metode_pembayaran === $paymentMethod) {
                        if (in_array('dpp', $selectedItemKeys, true)) {
                            VoucherDiscountService::attachTransaksiToActiveUsage($lockedProspek, $existingPending);
                        }
                        return $existingPending;
                    }
                } elseif ($normalizedCategory === Transaksi::KATEGORI_PENDAFTARAN) {
                    $expectedDefault = (int) ($catalog['pendaftaran']['price'] ?? self::getBiayaPendaftaran());
                    if ((int) round($existingPending->nominal) === $expectedDefault
                        && $existingPending->metode_pembayaran === $paymentMethod) {
                        return $existingPending;
                    }
                } else {
                    if ($existingPending->metode_pembayaran === $paymentMethod) {
                        return $existingPending;
                    }
                }
            }

            // 3. Tentukan nominal dan rincian transaksi secara otoritatif di backend
            $aktifTa = TahunAkademik::getAktif();
            $nominal = 0;
            $detail = '';
            $jenis = $normalizedCategory;

            if ($normalizedCategory === Transaksi::KATEGORI_PENDAFTARAN) {
                if (!empty($selectedItemKeys)) {
                    $calculated = self::calculateItems($selectedItemKeys, $lockedProspek, $uktPeriod);
                    $nominal = $calculated['total'];
                    $detail = $calculated['summary'];
                } else {
                    $nominal = (int) ($catalog['pendaftaran']['price'] ?? self::getBiayaPendaftaran());
                    $detail = '• ' . ($catalog['pendaftaran']['name'] ?? 'Biaya Pendaftaran PMB UCIC') . ' (Rp ' . number_format($nominal, 0, ',', '.') . ')';
                }
                $jenis = (count($selectedItemKeys) === 1 && $selectedItemKeys[0] === 'ukt') ? 'UKT' : 'Beli Formulir';
            } elseif ($normalizedCategory === Transaksi::KATEGORI_DP) {
                $nominal = self::getBiayaDP();
                $detail = 'Pembayaran Down Payment (DP) PMB UCIC';
                $jenis = 'DP/Konversi';
            } elseif ($normalizedCategory === Transaksi::KATEGORI_PELUNASAN) {
                $sisaTagihan = self::calculateRemainingPelunasan($lockedProspek);
                if ($sisaTagihan <= 0) {
                    throw new InvalidArgumentException("Seluruh tagihan kuliah telah lunas. Tidak ada sisa tagihan pelunasan untuk calon mahasiswa '{$lockedProspek->name}'.");
                }
                $nominal = $sisaTagihan;
                $detail = 'Pelunasan Biaya Kuliah PMB UCIC';
                $jenis = 'Pelunasan';
            }

            $isZeroVoucherDppCheckout = ($nominal === 0 && $normalizedCategory === Transaksi::KATEGORI_PENDAFTARAN && in_array('dpp', $selectedItemKeys, true) && !empty($catalog['dpp']['discount_amount']));

            if ($nominal <= 0 && !$isZeroVoucherDppCheckout) {
                throw new InvalidArgumentException("Nominal pembayaran tidak valid untuk kategori {$normalizedCategory}.");
            }

            // 4. Buat Order ID unik dan aman
            $catCode = match ($normalizedCategory) {
                Transaksi::KATEGORI_DP => 'DP',
                Transaksi::KATEGORI_PELUNASAN => 'LUNAS',
                default => 'REG',
            };
            $orderId = 'PMB-UCIC-' . $lockedProspek->id . '-' . $catCode . '-' . time() . rand(10, 99);
            while (Transaksi::where('order_id', $orderId)->exists()) {
                $orderId = 'PMB-UCIC-' . $lockedProspek->id . '-' . $catCode . '-' . time() . rand(100, 999);
            }

            $notes = ($paymentMethod === 'TRANSFER_MANUAL')
                ? "Pembayaran {$normalizedCategory} PMB via transfer manual rekening bank kampus."
                : "Pembayaran {$normalizedCategory} PMB online via Midtrans Snap.";
            if ($isZeroVoucherDppCheckout) {
                $paymentMethod = 'VOUCHER';
                $notes = 'Pembayaran DPP PMB lunas penuh menggunakan voucher diskon 100%.';
            }

            // Jika ada transaksi pending sebelumnya yang tidak bisa dipakai ulang (rincian berbeda atau forceNew),
            // jangan timpa order_id-nya; tandai sebagai digantikan agar record & order_id lama tetap terlacak di DB
            if ($existingPending) {
                $existingPending->update([
                    'payment_status'   => Transaksi::STATUS_REJECTED,
                    'rejected_at'      => now(),
                    'rejection_reason' => 'Digantikan oleh transaksi checkout baru.',
                ]);
            }

            $createdTransaksi = Transaksi::create([
                'order_id'          => $orderId,
                'prospek_id'        => $lockedProspek->id,
                'user_id'           => $user?->id,
                'jenis'             => $jenis,
                'kategori'          => $savedCategory,
                'nominal'           => $nominal,
                'detail_pembayaran' => $detail,
                'selected_items'    => !empty($selectedItemKeys) ? array_values($selectedItemKeys) : null,
                'metode_pembayaran' => $paymentMethod,
                'payment_status'    => $isZeroVoucherDppCheckout ? Transaksi::STATUS_VERIFIED : Transaksi::STATUS_PENDING,
                'verified_at'       => $isZeroVoucherDppCheckout ? now() : null,
                'tanggal'           => now(),
                'notes'             => $notes,
                'academic_year_id'  => $aktifTa?->id,
            ]);

            $activeUsage = VoucherDiscountService::getEffectiveDppUsage($lockedProspek);
            if ($activeUsage && $activeUsage->status === VoucherUsage::STATUS_APPLIED) {
                VoucherDiscountService::attachTransaksiToActiveUsage($lockedProspek, $createdTransaksi);
                if ($createdTransaksi->payment_status === Transaksi::STATUS_VERIFIED) {
                    VoucherDiscountService::syncUsageForTransaksi($createdTransaksi);
                }
            }

            return $createdTransaksi;
        });
    }

    /**
     * Dapatkan tagihan pendaftaran yang sudah ada atau buat transaksi lokal baru (Backward compatibility).
     *
     * @param array<string|int, mixed> $selectedItemKeys
     */
    public function getOrCreateRegistrationTransaksi(
        Prospek $prospek,
        ?User $user = null,
        bool $forceNew = false,
        array $selectedItemKeys = ['pendaftaran']
    ): Transaksi {
        return $this->createCategoryTransaksi(
            $prospek,
            Transaksi::KATEGORI_DP_DAFTAR,
            $user,
            $forceNew,
            $selectedItemKeys
        );
    }

    /**
     * Map nama bank atau metode dari BankAccount ke kode channel pembayaran Midtrans Snap.
     *
     * @param string $bankName
     * @return string|null
     */
    public static function mapBankNameToMidtransChannel(string $bankName): ?string
    {
        $clean = strtolower(trim($bankName));
        $clean = preg_replace('/^(bank|pt\.?\s*bank)\s+/i', '', $clean);
        $clean = trim($clean);

        if (str_contains($clean, 'mandiri')) {
            return 'echannel'; // Midtrans Mandiri Bill Payment / VA
        }
        if (str_contains($clean, 'bca')) {
            return 'bca_va';
        }
        if (str_contains($clean, 'bni')) {
            return 'bni_va';
        }
        if (str_contains($clean, 'bri')) {
            return 'bri_va';
        }
        if (str_contains($clean, 'permata')) {
            return 'permata_va';
        }
        if (str_contains($clean, 'cimb')) {
            return 'cimb_va';
        }
        if (str_contains($clean, 'danamon')) {
            return 'danamon_va';
        }
        if (str_contains($clean, 'qris')) {
            return 'qris';
        }
        if (str_contains($clean, 'gopay')) {
            return 'gopay';
        }
        if (str_contains($clean, 'shopee')) {
            return 'shopeepay';
        }

        // Default VA untuk bank lainnya di Indonesia via ATM Bersama / Prima / ALTO
        return 'other_va';
    }

    /**
     * Tentukan channel pembayaran Midtrans yang diaktifkan secara dinamis
     * berdasarkan daftar rekening bank yang aktif di Admin.
     *
     * @return array<string>
     */
    public static function resolveEnabledPayments(): array
    {
        try {
            $activeBanks = \App\Models\BankAccount::active()->get();
            if ($activeBanks->isEmpty()) {
                return [];
            }

            $channels = [];
            foreach ($activeBanks as $bank) {
                $channel = self::mapBankNameToMidtransChannel($bank->bank_name);
                if ($channel && !in_array($channel, $channels, true)) {
                    $channels[] = $channel;
                }
            }

            return $channels;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Susun payload parameter Snap API dengan konfigurasi redirect callbacks dinamis.
     * Mencegah redirect ke domain default IANA (example.com).
     * Callback selalu mengarah ke URL lokal resmi: http://127.0.0.1:8000/pmb/akun/bayar
     *
     * @return array<string, mixed>
     */
    public function buildSnapPayload(Transaksi $transaksi): array
    {
        $prospek = $transaksi->prospek;
        if (!$prospek) {
            throw new ModelNotFoundException("Data calon mahasiswa untuk transaksi {$transaksi->order_id} tidak ditemukan.");
        }

        $grossAmount = (int) round($transaksi->nominal);
        $customerEmail = $prospek->email ?: ($prospek->whatsapp . '@pmb.cic.ac.id');

        // Dynamic callback URLs: prioritaskan dari config/services.php atau .env,
        // dengan fallback aman ke APP_URL aplikasi Laravel yang aktif.
        // Abaikan & cegah placeholder domain IANA (example.com / example.org / example.net).
        $appUrl = rtrim(config('app.url', ''), '/');
        $defaultRedirectUrl = ($appUrl && !str_starts_with($appUrl, 'http://localhost') && !str_starts_with($appUrl, 'http://127.0.0.1'))
            ? ($appUrl . '/pmb/akun/bayar')
            : url('/pmb/akun/bayar');

        $resolveCallbackUrl = function (?string $configuredUrl) use ($defaultRedirectUrl): string {
            if (empty($configuredUrl)) {
                return $defaultRedirectUrl;
            }

            $trimmed = trim($configuredUrl);
            $lower = strtolower($trimmed);

            // Cegah & ganti domain placeholder IANA (example.com / example.org / example.net)
            if (str_contains($lower, 'example.com') || str_contains($lower, 'example.org') || str_contains($lower, 'example.net')) {
                return $defaultRedirectUrl;
            }

            // Cegah redirect ke localhost/127.0.0.1 ketika aplikasi berjalan di environment production
            if (app()->isProduction() && (str_contains($lower, 'localhost') || str_contains($lower, '127.0.0.1'))) {
                return $defaultRedirectUrl;
            }

            return $trimmed;
        };

        $finishUrl = $resolveCallbackUrl(config('services.midtrans.finish_redirect_url'));
        $unfinishUrl = $resolveCallbackUrl(config('services.midtrans.unfinish_redirect_url'));
        $errorUrl = $resolveCallbackUrl(config('services.midtrans.error_redirect_url'));

        $itemDetails = $this->resolveItemDetailsForTransaksi($transaksi);

        return [
            'transaction_details' => [
                'order_id'     => $transaksi->order_id,
                'gross_amount' => $grossAmount,
            ],
            'customer_details' => [
                'first_name' => $prospek->name,
                'email'      => $customerEmail,
                'phone'      => $prospek->whatsapp,
            ],
            'item_details' => $itemDetails,
            'callbacks' => [
                'finish'   => $finishUrl,
                'unfinish' => $unfinishUrl,
                'error'    => $errorUrl,
            ],
        ];
    }

    /**
     * Buat atau ambil Snap Token dari Midtrans.
     * Jika transaksi lokal sudah memiliki snap_token valid dan tidak diminta force fresh,
     * langsung gunakan kembali tanpa memanggil API berulang.
     *
     * @return array{token: string, redirect_url: ?string}
     */
    public function createSnapToken(Transaksi $transaksi, bool $forceFresh = false): array
    {
        if (!empty($transaksi->snap_token) && (!$forceFresh || $transaksi->payment_status === Transaksi::STATUS_PENDING)) {
            return [
                'token'        => $transaksi->snap_token,
                'redirect_url' => $transaksi->snap_redirect_url,
            ];
        }

        self::configure();

        $params = $this->buildSnapPayload($transaksi);

        try {
            $snapResponse = Snap::createTransaction($params);

            $token = is_object($snapResponse) ? ($snapResponse->token ?? '') : ($snapResponse['token'] ?? '');
            $redirectUrl = is_object($snapResponse) ? ($snapResponse->redirect_url ?? null) : ($snapResponse['redirect_url'] ?? null);

            if (empty($token)) {
                throw new \RuntimeException('Gagal memperoleh Snap Token dari Midtrans.');
            }

            $transaksi->update([
                'snap_token'        => $token,
                'snap_redirect_url' => $redirectUrl,
            ]);

            return [
                'token'        => $token,
                'redirect_url' => $redirectUrl,
            ];
        } catch (\Throwable $e) {
            Log::error('Midtrans Snap creation error', [
                'order_id' => $transaksi->order_id,
                'message'  => $e->getMessage(),
            ]);

            if (app()->runningUnitTests()) {
                $mockToken = 'MOCK-SNAP-TOKEN-' . md5($transaksi->order_id);
                $mockRedirect = 'https://app.sandbox.midtrans.com/snap/v2/vtweb/' . $mockToken;
                $transaksi->update([
                    'snap_token'        => $mockToken,
                    'snap_redirect_url' => $mockRedirect,
                ]);

                return [
                    'token'        => $mockToken,
                    'redirect_url' => $mockRedirect,
                ];
            }

            throw new \RuntimeException('Gagal menghubungkan ke gerbang pembayaran Midtrans: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Validasi Signature Key resmi dari Midtrans IPN/Webhook.
     * Formula: SHA512(order_id + status_code + gross_amount + ServerKey)
     */
    public function verifySignature(string $orderId, string $statusCode, string $grossAmount, string $signatureKey): bool
    {
        $serverKey = (string) config('services.midtrans.server_key');
        if (empty($serverKey)) {
            return false;
        }

        // Format gross_amount: Midtrans mengirim dengan 2 desimal atau tanpa desimal (mis. '300000.00' atau '300000')
        $expectedHashes = [
            hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey),
        ];

        if (str_contains($grossAmount, '.')) {
            $intAmount = explode('.', $grossAmount)[0];
            $expectedHashes[] = hash('sha512', $orderId . $statusCode . $intAmount . $serverKey);
        } else {
            $expectedHashes[] = hash('sha512', $orderId . $statusCode . number_format((float) $grossAmount, 2, '.', '') . $serverKey);
        }

        foreach ($expectedHashes as $expected) {
            if (hash_equals($expected, $signatureKey)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Memproses notifikasi webhook pembayaran dari server Midtrans secara idempotent & anti race-condition.
     *
     * @param array<string, mixed> $payload
     * @param bool $requireSignature Wajib true untuk webhook publik; false khusus hasil API status resmi Midtrans.
     * @return array<string, mixed>
     */
    public function processNotification(array $payload, bool $requireSignature = true): array
    {
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');
        $transactionStatus = (string) ($payload['transaction_status'] ?? '');
        $fraudStatus = (string) ($payload['fraud_status'] ?? '');
        $paymentType = (string) ($payload['payment_type'] ?? 'midtrans');
        if ($paymentType === 'bank_transfer') {
            if (!empty($payload['va_numbers'])) {
                $firstVa = is_array($payload['va_numbers']) ? ($payload['va_numbers'][0] ?? null) : null;
                $bank = is_object($firstVa) ? ($firstVa->bank ?? null) : (is_array($firstVa) ? ($firstVa['bank'] ?? null) : null);
                if (!empty($bank)) {
                    $paymentType = 'bank_transfer_' . strtolower($bank);
                }
            } elseif (!empty($payload['permata_va_number'])) {
                $paymentType = 'bank_transfer_permata';
            }
        }

        if (empty($orderId) || empty($statusCode) || empty($grossAmount) || empty($transactionStatus) || ($requireSignature && empty($signatureKey))) {
            Log::warning('Midtrans Notification: Payload tidak lengkap', ['order_id' => $orderId]);
            throw new InvalidArgumentException('Parameter notifikasi Midtrans tidak lengkap.');
        }

        // 1. Verifikasi Signature (wajib untuk webhook publik)
        if ($requireSignature && !$this->verifySignature($orderId, $statusCode, $grossAmount, $signatureKey)) {
            Log::warning('Midtrans Notification: Signature tidak valid', [
                'order_id'    => $orderId,
                'status_code' => $statusCode,
            ]);
            throw new InvalidArgumentException('Signature key notifikasi Midtrans tidak valid.');
        }

        // 2. Proses Status Pembayaran secara Atomik & Idempotent dengan Row-Level Locking
        return DB::transaction(function () use ($orderId, $grossAmount, $transactionStatus, $fraudStatus, $paymentType, $payload) {
            $transaksi = Transaksi::where('order_id', $orderId)->lockForUpdate()->first();
            if (!$transaksi) {
                Log::error('Midtrans Notification: Transaksi lokal tidak ditemukan', ['order_id' => $orderId]);
                throw new ModelNotFoundException("Transaksi dengan Order ID {$orderId} tidak ditemukan di sistem.");
            }

            // Cocokkan Nominal Transaksi secara otoritatif
            $nominalExpected = (int) round((float) $transaksi->nominal);
            $nominalReceived = (int) round((float) $grossAmount);
            if ($nominalExpected !== $nominalReceived) {
                Log::error('Midtrans Notification: Nominal tidak cocok', [
                    'order_id' => $orderId,
                    'expected' => $nominalExpected,
                    'received' => $nominalReceived,
                ]);
                throw new InvalidArgumentException("Nominal pembayaran ({$nominalReceived}) tidak cocok dengan tagihan ({$nominalExpected}).");
            }

            $prospek = $transaksi->prospek_id
                ? Prospek::with('prodi')->where('id', $transaksi->prospek_id)->lockForUpdate()->first()
                : null;
            $oldPaymentStatus = $transaksi->payment_status;

            // Kasus 1: Pembayaran BERHASIL (settlement atau capture accept)
            $isPaid = ($transactionStatus === 'settlement') ||
                      ($transactionStatus === 'capture' && $fraudStatus === 'accept');

            if ($isPaid) {
                // Jika sudah verified sebelumnya, jangan update berulang kali (idempotent)
                if ($oldPaymentStatus === Transaksi::STATUS_VERIFIED) {
                    return [
                        'status'         => 'already_verified',
                        'order_id'       => $transaksi->order_id,
                        'payment_status' => Transaksi::STATUS_VERIFIED,
                        'message'        => 'Transaksi sudah terverifikasi sebelumnya.',
                    ];
                }

                // Cek apakah transaksi ini terhubung ke voucher yang sudah dibatalkan/dilepas
                $cancelledVoucherUsage = VoucherUsage::where('transaksi_id', $transaksi->id)
                    ->where('status', VoucherUsage::STATUS_CANCELLED)
                    ->lockForUpdate()
                    ->first();

                $notesUpdate = $transaksi->notes;
                if ($cancelledVoucherUsage) {
                    $notesUpdate = trim(($notesUpdate ? $notesUpdate . "\n" : '') . "[PERINGATAN] Pembayaran masuk untuk transaksi yang voucher diskonnya ({$cancelledVoucherUsage->voucher_code}) sudah dibatalkan. Potongan Rp " . number_format((int) $cancelledVoucherUsage->discount_amount, 0, ',', '.') . " tidak berlaku.");
                }

                $transaksi->update([
                    'payment_status'   => Transaksi::STATUS_VERIFIED,
                    'payment_type'     => $paymentType,
                    'fraud_status'     => $fraudStatus ?: 'accept',
                    'metode_pembayaran'=> 'MIDTRANS',
                    'transaction_time' => isset($payload['transaction_time']) ? Carbon::parse($payload['transaction_time']) : now(),
                    'verified_at'      => now(),
                    'rejected_by'      => null,
                    'rejected_at'      => null,
                    'rejection_reason' => null,
                    'notes'            => $notesUpdate,
                ]);

                // Update status prospek PMB secara akurat:
                // Hanya menjadi LUNAS jika SELURUH kewajiban pembayaran sudah terpenuhi (dan tidak ada voucher batal yang belum dilunasi)
                if ($prospek) {
                    $prospek->load('transaksis');
                    $oldStatus = $prospek->status;
                    $isAllPaid = !$cancelledVoucherUsage && self::areAllObligationsPaid($prospek);

                    if ($isAllPaid) {
                        $prospek->update([
                            'status'       => 'LUNAS',
                            'stage_number' => 7,
                        ]);

                        ProspekTimeline::create([
                            'prospek_id'    => $prospek->id,
                            'user_id'       => null,
                            'title'         => 'Pembayaran Berhasil Terkonfirmasi (Midtrans)',
                            'notes'         => "Pembayaran Order ID {$transaksi->order_id} sebesar Rp " . number_format($transaksi->nominal, 0, ',', '.') . " sukses dikonfirmasi via Midtrans ({$paymentType}). Seluruh kewajiban lunas; status prospek diperbarui menjadi LUNAS.",
                            'status_before' => $oldStatus,
                            'status_after'  => 'LUNAS',
                            'time'          => now(),
                        ]);
                    } else {
                        // Pembayaran sebagian komponen: jangan langsung ubah ke LUNAS
                        $targetStatus = $oldStatus;
                        $targetStage = $prospek->stage_number;
                        if (in_array(strtoupper((string) $oldStatus), ['', 'BARU', 'HOT', 'WARM', 'COLD'], true)) {
                            $targetStatus = (($prospek->status_formulir ?? '') === 'Sudah Isi') ? 'FORMULIR' : ($oldStatus ?: 'BARU');
                            $targetStage = (($prospek->status_formulir ?? '') === 'Sudah Isi') ? 5 : ($prospek->stage_number ?: 1);
                        }

                        if ($targetStatus !== $oldStatus || $targetStage !== $prospek->stage_number) {
                            $prospek->update([
                                'status'       => $targetStatus,
                                'stage_number' => $targetStage,
                            ]);
                        }

                        ProspekTimeline::create([
                            'prospek_id'    => $prospek->id,
                            'user_id'       => null,
                            'title'         => 'Pembayaran Komponen Terkonfirmasi (Midtrans)',
                            'notes'         => "Pembayaran Order ID {$transaksi->order_id} sebesar Rp " . number_format($transaksi->nominal, 0, ',', '.') . " sukses dikonfirmasi via Midtrans ({$paymentType}). Status prospek dipertahankan ({$targetStatus}) karena masih ada kewajiban lain yang belum lunas.",
                            'status_before' => $oldStatus,
                            'status_after'  => $targetStatus,
                            'time'          => now(),
                        ]);
                    }
                }

                Log::info('Midtrans Notification: Pembayaran berhasil', [
                    'order_id'     => $transaksi->order_id,
                    'payment_type' => $paymentType,
                ]);

                $transaksi->recordStatusChange(
                    null,
                    $oldPaymentStatus,
                    Transaksi::STATUS_VERIFIED,
                    'Terverifikasi otomatis melalui Pembayaran Online (' . ($paymentType ?: 'Gateway') . ')'
                );

                // Notifikasi ke seluruh role yang berwenang (Admin, CS, HM, SPV, Sales)
                PaymentNotificationService::notifyAllRoles($transaksi, 'verified');

                self::closeSupersededPendingTransactions($transaksi);

                // Kirim email bukti pembayaran otomatis setelah commit
                PaymentReceiptService::dispatchAfterCommit($transaksi, null);

                return [
                    'status'         => 'success',
                    'order_id'       => $transaksi->order_id,
                    'payment_status' => Transaksi::STATUS_VERIFIED,
                    'message'        => 'Pembayaran berhasil diverifikasi secara otomatis.',
                ];
            }

            // Kasus 2: Pembayaran PENDING
            if ($transactionStatus === 'pending') {
                if ($oldPaymentStatus === Transaksi::STATUS_VERIFIED) {
                    return [
                        'status'         => 'already_verified',
                        'order_id'       => $transaksi->order_id,
                        'payment_status' => Transaksi::STATUS_VERIFIED,
                        'message'        => 'Transaksi sudah terverifikasi sebelumnya; status pending diabaikan.',
                    ];
                }

                $transaksi->update([
                    'payment_status'   => Transaksi::STATUS_PENDING,
                    'payment_type'     => $paymentType,
                    'fraud_status'     => $fraudStatus,
                    'transaction_time' => isset($payload['transaction_time']) ? Carbon::parse($payload['transaction_time']) : now(),
                ]);

                PaymentNotificationService::notifyAllRoles($transaksi, 'pending');

                return [
                    'status'         => 'pending',
                    'order_id'       => $transaksi->order_id,
                    'payment_status' => Transaksi::STATUS_PENDING,
                    'message'        => 'Pembayaran sedang menunggu penyelesaian oleh calon mahasiswa.',
                ];
            }

            // Kasus 3: Pembayaran GAGAL, BATAL, KADALUARSA, DITOLAK
            $failedStatuses = ['deny', 'cancel', 'expire', 'refund', 'partial_refund'];
            if (in_array($transactionStatus, $failedStatuses)) {
                // JANGAN menimpa transaksi yang sudah sah diverifikasi dengan notifikasi kadaluarsa yang telat
                if ($oldPaymentStatus === Transaksi::STATUS_VERIFIED) {
                    Log::warning('Midtrans Notification: Mengabaikan status gagal untuk transaksi yang sudah verified', [
                        'order_id'           => $transaksi->order_id,
                        'transaction_status' => $transactionStatus,
                    ]);

                    return [
                        'status'         => 'ignored',
                        'order_id'       => $transaksi->order_id,
                        'payment_status' => Transaksi::STATUS_VERIFIED,
                        'message'        => 'Status gagal diabaikan karena transaksi sudah berstatus verified.',
                    ];
                }

                $reason = match ($transactionStatus) {
                    'expire'         => 'Waktu pembayaran kadaluarsa (Expired)',
                    'cancel'         => 'Pembayaran dibatalkan oleh calon mahasiswa (Cancelled)',
                    'deny'           => 'Pembayaran ditolak oleh penyedia pembayaran (Denied)',
                    'refund'         => 'Pembayaran telah dikembalikan (Refunded)',
                    'partial_refund' => 'Pembayaran dikembalikan sebagian (Partial Refund)',
                    default          => 'Pembayaran gagal melalui Midtrans (' . $transactionStatus . ')',
                };

                $transaksi->update([
                    'payment_status'   => Transaksi::STATUS_REJECTED,
                    'payment_type'     => $paymentType,
                    'fraud_status'     => $fraudStatus,
                    'rejected_at'      => now(),
                    'rejection_reason' => $reason,
                ]);

                if ($prospek) {
                    ProspekTimeline::create([
                        'prospek_id' => $prospek->id,
                        'user_id'    => null,
                        'title'      => 'Pembayaran PMB Online Gagal / Batal',
                        'notes'      => "Pembayaran Order ID {$transaksi->order_id} via Midtrans tidak berhasil. Keterangan: {$reason}",
                        'time'       => now(),
                    ]);
                }

                $eventType = ($transactionStatus === 'expire') ? 'expired' : 'failed';
                PaymentNotificationService::notifyAllRoles($transaksi, $eventType);

                return [
                    'status'         => 'failed',
                    'order_id'       => $transaksi->order_id,
                    'payment_status' => Transaksi::STATUS_REJECTED,
                    'message'        => $reason,
                ];
            }

            return [
                'status'         => 'unhandled',
                'order_id'       => $transaksi->order_id,
                'payment_status' => $transaksi->payment_status,
                'message'        => "Status transaksi Midtrans '{$transactionStatus}' dicatat.",
            ];
        });
    }

    /**
     * Sinkronisasi status transaksi langsung dari server Midtrans (API polling server-to-server).
     * Berguna untuk verifikasi status di lingkungan lokal/pengujian saat webhook server tidak dapat
     * menjangkau localhost, atau sebagai rekonsiliasi cadangan tanpa mempercayai redirect URL browser.
     */
    public function syncStatusFromMidtransApi(string $orderId): ?Transaksi
    {
        if (app()->runningUnitTests()) {
            return null;
        }

        self::configure();

        try {
            $statusResponse = \Midtrans\Transaction::status($orderId);
            $payload = (array) $statusResponse;

            // Sinkronisasi langsung dari API server-to-server Midtrans (dengan ServerKey) tidak selalu membawa signature_key
            $this->processNotification($payload, false);

            return Transaksi::where('order_id', $orderId)->first();
        } catch (\Throwable $e) {
            Log::info("Midtrans sync status check for order {$orderId}: " . $e->getMessage());
            return null;
        }
    }
}
