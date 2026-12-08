@extends('pmb.portal.layout')

@section('title', 'Pembayaran Biaya PMB UCIC')

@push('styles')
    @php
        $snapJsUrl = config('services.midtrans.is_production')
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js';
        $clientKey = (string) config('services.midtrans.client_key');
    @endphp
    <script src="{{ $snapJsUrl }}" data-client-key="{{ $clientKey }}"></script>
    <style>
        #snap-container {
            width: 100% !important;
            min-height: 560px !important;
            display: flex;
            justify-content: center;
        }
        #snap-container iframe {
            width: 100% !important;
            min-height: 560px !important;
            border-radius: 1rem;
        }
        iframe#snap-midtrans {
            z-index: 999999 !important;
        }
    </style>
@endpush

@php
    $prodi = $prospek?->prodi ?: ($prospek?->prodi_id ? \App\Models\Prodi::find($prospek->prodi_id) : null);
    $catalog = $catalog ?? \App\Services\MidtransService::getBiayaCatalog($prospek ?? null);
    $activeUktOptions = $activeUktOptions ?? \App\Services\MidtransService::getActiveUktCatalogOptions($prospek ?? null);
    $initialUktPeriod = $initialUktPeriod ?? ($catalog['ukt']['period'] ?? (array_key_first($activeUktOptions) ?: ''));

    $pricePendaftaran  = (int) ($catalog['pendaftaran']['price'] ?? ($prodi && isset($prodi->biaya_pendaftaran) ? (int) $prodi->biaya_pendaftaran : 300000));
    $pricePerlengkapan = (int) ($catalog['perlengkapan']['price'] ?? ($prodi && isset($prodi->biaya_perlengkapan) ? (int) $prodi->biaya_perlengkapan : 600000));
    $priceDpp          = (int) ($catalog['dpp']['price'] ?? ($prodi && isset($prodi->biaya_dpp) ? (int) $prodi->biaya_dpp : 500000));
    $dppBasePrice      = (int) ($catalog['dpp']['base_price'] ?? ($prodi && isset($prodi->biaya_dpp) ? (int) $prodi->biaya_dpp : $priceDpp));
    $dppPaidPartial    = (int) ($catalog['dpp']['paid_partial'] ?? 0);
    $dppBeforeDiscount = (int) ($catalog['dpp']['remaining_before_discount'] ?? $priceDpp);
    $dppDiscountAmount = (int) ($catalog['dpp']['discount_amount'] ?? 0);
    $dppSummary        = $dppSummary ?? \App\Services\VoucherDiscountService::getDppSummary($prospek ?? null, $initialUktPeriod);
    $appliedVoucher    = $appliedVoucher ?? \App\Services\VoucherDiscountService::formatUsageForDisplay($dppSummary['active_usage'] ?? null);
    $priceUangGedung   = (int) ($catalog['uang_gedung']['price'] ?? ($prodi && isset($prodi->biaya_uang_gedung) ? (int) $prodi->biaya_uang_gedung : 0));
    $priceUkt          = (int) ($catalog['ukt']['price'] ?? ($initialUktPeriod && isset($activeUktOptions[$initialUktPeriod]) ? $activeUktOptions[$initialUktPeriod]['nominal'] : 0));

    $paidItems = $paidItems ?? (\App\Services\MidtransService::resolvePaidItems($prospek ?? null));
    $paymentGate = $paymentGate ?? \App\Services\MidtransService::getSequentialGateState($prospek ?? null, $initialUktPeriod);
    $waitingItems = $paymentGate['waiting_verification'] ?? \App\Services\MidtransService::resolveWaitingVerificationItems($prospek ?? null);
    $unlocked = $paymentGate['unlocked'] ?? ['pendaftaran' => true, 'perlengkapan' => true, 'dpp' => true, 'uang_gedung' => true, 'ukt' => true];
    $lockReasons = $paymentGate['lock_reasons'] ?? [];

    $initialItems = $initialItems ?? ($transaksi ? \App\Services\MidtransService::resolveInitialItems($transaksi) : ['pendaftaran' => false, 'perlengkapan' => false, 'dpp' => false, 'uang_gedung' => false, 'ukt' => false]);
    foreach (['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'] as $_k) {
        if (!empty($paidItems[$_k]) || !empty($waitingItems[$_k])) {
            $initialItems[$_k] = false;
        }
    }
    if (empty($initialItems['pendaftaran']))  $initialItems['pendaftaran'] = false;
    if (empty($initialItems['perlengkapan'])) $initialItems['perlengkapan'] = false;
    if (empty($initialItems['dpp']))          $initialItems['dpp'] = false;
    if (empty($initialItems['uang_gedung']))   $initialItems['uang_gedung'] = false;
    if (empty($initialItems['ukt']))          $initialItems['ukt'] = false;
    // Pastikan dependensi berurutan (Pendaftaran -> Perlengkapan -> DPP -> Uang Gedung -> UKT) terpenuhi untuk initialItems
    // Komponen yang Rp 0 / gratis otomatis dianggap terpenuhi dan langsung meneruskan akses ke komponen berikutnya
    $pendaftaranSatisfied = !empty($paidItems['pendaftaran']) || !empty($waitingItems['pendaftaran']) || $pricePendaftaran <= 0 || !empty($initialItems['pendaftaran']);
    if (!$pendaftaranSatisfied) {
        $initialItems['perlengkapan'] = false;
    }
    $perlengkapanSatisfied = $pendaftaranSatisfied && (!empty($paidItems['perlengkapan']) || !empty($waitingItems['perlengkapan']) || $pricePerlengkapan <= 0 || !empty($initialItems['perlengkapan']));
    if (!$perlengkapanSatisfied) {
        $initialItems['dpp'] = false;
    }
    $dppSatisfied = $perlengkapanSatisfied && (!empty($paidItems['dpp']) || !empty($waitingItems['dpp']) || $dppBeforeDiscount <= 0 || !empty($initialItems['dpp']));
    if (!$dppSatisfied) {
        $initialItems['uang_gedung'] = false;
    }
    $uangGedungSatisfied = $dppSatisfied && (!empty($paidItems['uang_gedung']) || !empty($waitingItems['uang_gedung']) || $priceUangGedung <= 0 || !empty($initialItems['uang_gedung']));
    if (!$uangGedungSatisfied) {
        $initialItems['ukt'] = false;
    }

    $initialTotal = $initialTotal ?? 0;
    $activeCategory = \App\Models\Transaksi::KATEGORI_PENDAFTARAN;
    $isOnlineMethodActive = $isOnlineMethodActive ?? \App\Models\PaymentMethod::isMethodActive(\App\Models\PaymentMethod::CODE_ONLINE);
    $offlinePaymentMethods = $offlinePaymentMethods ?? \App\Models\PaymentMethod::active()->manualOrOffline()->get();
    $defaultPayMethod = $isOnlineMethodActive ? 'online' : ($offlinePaymentMethods->first()?->code ?? '');
@endphp

@section('content')
<div class="max-w-4xl mx-auto space-y-6"
     id="pmb-pembayaran-container"
     x-init="
         if (status !== 'verified' && orderId) { checkStatusOnce(); }
     "
     x-data="{
         orderId: '{{ $transaksi?->order_id ?? '' }}',
         prospekId: {{ $prospek->id }},
         status: '{{ $transaksi?->payment_status ?? 'unpaid' }}',
         snapToken: '{{ $transaksi?->snap_token ?? '' }}',
         activeCategory: '{{ $activeCategory }}',
         loading: false,
         pollingInterval: null,
         selectedMethod: '{{ $defaultPayMethod }}',
         selectedOfflineCode: '{{ $offlinePaymentMethods->first()?->code ?? '' }}',
         offlineBankId: '{{ $bankAccounts->first()?->id ?? '' }}',
         snapEmbedModalOpen: false,
         manualModalOpen: false,
         detailPendingModalOpen: false,
         selectedPending: {
             id: null,
             orderId: '',
             kategori: '',
             detail: '',
             nominal: 0,
             nominalFormatted: '',
             tanggal: '',
             metode: '',
             snapToken: ''
         },
         selectedBankId: {{ $bankAccounts->first()?->id ?? 0 }},
         uktOptions: {{ json_encode($activeUktOptions) }},
         selectedUktPeriod: '{{ $initialUktPeriod }}',
         uktDropdownOpen: false,
         paidItems: {
             pendaftaran: {{ !empty($paidItems['pendaftaran']) ? 'true' : 'false' }},
             perlengkapan: {{ !empty($paidItems['perlengkapan']) ? 'true' : 'false' }},
             dpp: {{ !empty($paidItems['dpp']) ? 'true' : 'false' }},
             uang_gedung: {{ !empty($paidItems['uang_gedung']) ? 'true' : 'false' }},
             ukt: {{ !empty($paidItems['ukt']) ? 'true' : 'false' }}
         },
         waitingItems: {
             pendaftaran: {{ !empty($waitingItems['pendaftaran']) ? 'true' : 'false' }},
             perlengkapan: {{ !empty($waitingItems['perlengkapan']) ? 'true' : 'false' }},
             dpp: {{ !empty($waitingItems['dpp']) ? 'true' : 'false' }},
             uang_gedung: {{ !empty($waitingItems['uang_gedung']) ? 'true' : 'false' }},
             ukt: {{ !empty($waitingItems['ukt']) ? 'true' : 'false' }}
         },
         unlocked: {
             pendaftaran: {{ !empty($unlocked['pendaftaran']) ? 'true' : 'false' }},
             perlengkapan: {{ !empty($unlocked['perlengkapan']) ? 'true' : 'false' }},
             dpp: {{ !empty($unlocked['dpp']) ? 'true' : 'false' }},
             uang_gedung: {{ !empty($unlocked['uang_gedung']) ? 'true' : 'false' }},
             ukt: {{ !empty($unlocked['ukt']) ? 'true' : 'false' }}
         },
                   items: {
              pendaftaran: {{ (!empty($paidItems['pendaftaran']) || !empty($waitingItems['pendaftaran'])) ? 'false' : (!empty($initialItems['pendaftaran']) ? 'true' : 'false') }},
              perlengkapan: {{ (!empty($paidItems['perlengkapan']) || !empty($waitingItems['perlengkapan'])) ? 'false' : ((!empty($initialItems['perlengkapan']) && $pendaftaranSatisfied) ? 'true' : 'false') }},
              dpp: {{ (!empty($paidItems['dpp']) || !empty($waitingItems['dpp'])) ? 'false' : ((!empty($initialItems['dpp']) && $perlengkapanSatisfied) ? 'true' : 'false') }},
              uang_gedung: {{ (!empty($paidItems['uang_gedung']) || !empty($waitingItems['uang_gedung'])) ? 'false' : ((!empty($initialItems['uang_gedung']) && $dppSatisfied) ? 'true' : 'false') }},
              ukt: {{ (!empty($paidItems['ukt']) || !empty($waitingItems['ukt'])) ? 'false' : ((!empty($initialItems['ukt']) && $uangGedungSatisfied) ? 'true' : 'false') }}
          },
          get isPendaftaranSatisfied() {
              return Boolean(this.paidItems.pendaftaran || this.waitingItems.pendaftaran || this.prices.pendaftaran <= 0 || this.items.pendaftaran);
          },
          get isPerlengkapanSatisfied() {
              return Boolean(this.isPendaftaranSatisfied && (this.paidItems.perlengkapan || this.waitingItems.perlengkapan || this.prices.perlengkapan <= 0 || this.items.perlengkapan));
          },
          get isDppSatisfied() {
              return Boolean(this.isPerlengkapanSatisfied && (this.paidItems.dpp || this.waitingItems.dpp || this.dppBeforeDiscount <= 0 || this.items.dpp));
          },
          get isUangGedungSatisfied() {
              return Boolean(this.isDppSatisfied && (this.paidItems.uang_gedung || this.waitingItems.uang_gedung || this.prices.uang_gedung <= 0 || this.items.uang_gedung));
          },
          isPerlengkapanDisabled() {
              if (this.paidItems.perlengkapan || this.waitingItems.perlengkapan) return true;
              return !this.isPendaftaranSatisfied;
          },
          isDppDisabled() {
              if (this.paidItems.dpp || this.waitingItems.dpp) return true;
              return !this.isPerlengkapanSatisfied;
          },
          isUangGedungDisabled() {
              if (this.paidItems.uang_gedung || this.waitingItems.uang_gedung) return true;
              return !this.isDppSatisfied;
          },
          isUktDisabled() {
              if (this.paidItems.ukt || this.waitingItems.ukt) return true;
              return !this.isUangGedungSatisfied;
          },
         prices: {
             pendaftaran: {{ $pricePendaftaran }},
             perlengkapan: {{ $pricePerlengkapan }},
             dpp: {{ $priceDpp }},
             uang_gedung: {{ $priceUangGedung }},
             ukt: {{ $priceUkt }}
         },
         dppBasePrice: {{ $dppBasePrice }},
         dppBeforeDiscount: {{ $dppBeforeDiscount }},
         dppPaidPartial: {{ $dppPaidPartial }},
         appliedVoucher: {{ json_encode($appliedVoucher) }},
         voucherCodeInput: '{{ $appliedVoucher['voucher_code'] ?? '' }}',
         voucherLoading: false,
         voucherMessage: '',
         voucherMessageType: 'success',
         get allComponentsSelected() {
             const keys = ['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'];
             return keys.every(k => {
                 const isChecked = Boolean(this.items[k]);
                 const isPaid = Boolean(this.paidItems[k]);
                 const isFree = (k === 'dpp') ? (Number(this.dppBasePrice) <= 0) : (Number(this.prices[k]) <= 0);
                 return isChecked || isPaid || isFree;
             });
         },
         get subtotal() {
             let sum = 0;
             if (this.items.pendaftaran && !this.paidItems.pendaftaran && !this.waitingItems.pendaftaran && this.prices.pendaftaran > 0) sum += this.prices.pendaftaran;
             if (this.items.perlengkapan && !this.paidItems.perlengkapan && !this.waitingItems.perlengkapan && this.prices.perlengkapan > 0) sum += this.prices.perlengkapan;
             if (this.items.dpp && !this.paidItems.dpp && !this.waitingItems.dpp && this.prices.dpp > 0) sum += this.prices.dpp;
             if (this.items.uang_gedung && !this.paidItems.uang_gedung && !this.waitingItems.uang_gedung && this.prices.uang_gedung > 0) sum += this.prices.uang_gedung;
             if (this.items.ukt && !this.paidItems.ukt && !this.waitingItems.ukt && this.prices.ukt > 0) sum += this.prices.ukt;
             return sum;
         },
         get voucherDiscount() {
             if (this.allComponentsSelected && this.appliedVoucher && Number(this.appliedVoucher.discount_amount) > 0) {
                 return Math.min(this.subtotal, Number(this.appliedVoucher.discount_amount));
             }
             return 0;
         },
         get total() {
             return Math.max(0, this.subtotal - this.voucherDiscount);
         },
         get canZeroVoucherCheckout() {
             return Boolean(this.allComponentsSelected && this.subtotal > 0 && this.total === 0 && this.voucherDiscount > 0);
         },
         get hasPayableSelection() {
             return this.total > 0 || this.canZeroVoucherCheckout;
         },
         get allItemsPaid() {
             const keys = ['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'];
             return keys.every(k => {
                 if (k === 'dpp') {
                     return this.paidItems.dpp || this.dppBeforeDiscount <= 0;
                 }
                 return this.paidItems[k] || (this.prices[k] || 0) <= 0;
             });
         },
         formatRupiah(num) {
             num = Number(num) || 0;
             return 'Rp ' + num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
         },
         copiedId: null,
         copyText(text, id) {
             if (!text) return;
             if (navigator.clipboard && window.isSecureContext) {
                 navigator.clipboard.writeText(text);
             } else {
                 const textArea = document.createElement('textarea');
                 textArea.value = text;
                 textArea.style.position = 'fixed';
                 textArea.style.left = '-999999px';
                 textArea.style.top = '-999999px';
                 document.body.appendChild(textArea);
                 textArea.focus();
                 textArea.select();
                 document.execCommand('copy');
                 textArea.remove();
             }
             this.copiedId = id;
             setTimeout(() => {
                 if (this.copiedId === id) this.copiedId = null;
             }, 2000);
         },
         selectUktPeriod(key) {
             if (this.paidItems.ukt) return;
             this.selectedUktPeriod = key;
             this.onUktPeriodChange();
             this.uktDropdownOpen = false;
             const el = document.getElementById('select-ukt-period');
             if (el) {
                 el.value = key;
                 el.dispatchEvent(new Event('change'));
             }
         },
         onUktPeriodChange() {
             const opt = this.uktOptions[this.selectedUktPeriod];
             this.prices.ukt = opt ? Number(opt.nominal || 0) : 0;
             if (this.paidItems.ukt || this.isUktDisabled()) {
                 this.items.ukt = false;
             }
             this.snapToken = null;
         },
         onItemChange() {
             // 1. Biaya Pendaftaran
             if (this.paidItems.pendaftaran) {
                 this.items.pendaftaran = false;
             }

             // 2. Biaya Perlengkapan (berurutan setelah Pendaftaran)
             if (this.paidItems.perlengkapan || !this.isPendaftaranSatisfied) {
                 this.items.perlengkapan = false;
             }

             // 3. DPP (berurutan setelah Perlengkapan)
             if (this.paidItems.dpp || !this.isPerlengkapanSatisfied) {
                 this.items.dpp = false;
             }

             // 4. Uang Gedung (berurutan setelah DPP)
             if (this.paidItems.uang_gedung || !this.isDppSatisfied) {
                 this.items.uang_gedung = false;
             }

             // 5. UKT (berurutan setelah Uang Gedung)
             if (this.paidItems.ukt || !this.isUangGedungSatisfied) {
                 this.items.ukt = false;
             }

             this.snapToken = null;
         },

         async applyVoucher() {
             if (!this.allComponentsSelected) {
                 this.voucherMessageType = 'error';
                 this.voucherMessage = 'Voucher hanya dapat digunakan jika seluruh 5 komponen biaya dipilih.';
                 return;
             }
             const code = (this.voucherCodeInput || '').trim().toUpperCase();
             if (!code) {
                 this.voucherMessageType = 'error';
                 this.voucherMessage = 'Silakan masukkan kode voucher terlebih dahulu.';
                 return;
             }
             this.voucherLoading = true;
             this.voucherMessage = '';
             try {
                 const orderedKeys = ['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'];
                 const selectedKeys = orderedKeys.filter(k => {
                     const isChecked = Boolean(this.items[k]);
                     const isPaid = Boolean(this.paidItems[k]);
                     const isFree = (k === 'dpp') ? (Number(this.dppBasePrice) <= 0) : (Number(this.prices[k]) <= 0);
                     return isChecked || isPaid || isFree;
                 });
                 const res = await fetch('{{ route('pmb.akun.voucher.apply') }}', {
                     method: 'POST',
                     headers: {
                         'Content-Type': 'application/json',
                         'X-CSRF-TOKEN': '{{ csrf_token() }}',
                         'Accept': 'application/json'
                     },
                     body: JSON.stringify({
                         code,
                         items: selectedKeys,
                         ukt_period: this.selectedUktPeriod
                     })
                 });
                 const data = await res.json();
                 if (!res.ok || !data.success) {
                     throw new Error(data.message || 'Kode voucher tidak dapat digunakan.');
                 }
                 this.appliedVoucher = data.voucher;
                 this.voucherCodeInput = data.voucher?.voucher_code || code;
                 this.snapToken = null;
                 this.voucherMessageType = 'success';
                 this.voucherMessage = data.message || 'Voucher berhasil diterapkan!';
                 
             } catch (e) {
                 this.voucherMessageType = 'error';
                 this.voucherMessage = e.message || 'Gagal memvalidasi kode voucher.';
             } finally {
                 this.voucherLoading = false;
             }
         },

         async removeAppliedVoucher() {
             this.voucherLoading = true;
             this.voucherMessage = '';
             try {
                 const res = await fetch('{{ route('pmb.akun.voucher.remove') }}', {
                     method: 'POST',
                     headers: {
                         'Content-Type': 'application/json',
                         'X-CSRF-TOKEN': '{{ csrf_token() }}',
                         'Accept': 'application/json'
                     },
                     body: JSON.stringify({})
                 });
                 const data = await res.json();
                 if (!res.ok || !data.success) {
                     throw new Error(data.message || 'Gagal membatalkan voucher.');
                 }
                 this.appliedVoucher = null;
                 this.voucherCodeInput = '';
                 this.snapToken = null;
                 this.voucherMessageType = 'success';
                 this.voucherMessage = data.message || 'Voucher dibatalkan.';
                 
             } catch (e) {
                 this.voucherMessageType = 'error';
                 this.voucherMessage = e.message || 'Gagal membatalkan voucher.';
             } finally {
                 this.voucherLoading = false;
             }
         },

         openDetailPending(item) {
             this.selectedPending = item;
             this.detailPendingModalOpen = true;
         },

         openSnapPay(token, orderId) {
             const targetOrderId = orderId || this.orderId;
             const targetToken = token || (targetOrderId === this.orderId ? this.snapToken : '');

             if (targetOrderId) {
                 this.orderId = targetOrderId;
             }
             if (targetToken) {
                 this.snapToken = targetToken;
             }

             if (!targetToken && targetOrderId) {
                 window.location.href = '{{ url('/pmb/bayar') }}/' + targetOrderId;
                 return;
             }

             if (!targetToken) {
                 this.payCategoryNow(this.activeCategory);
                 return;
             }

             if (!window.snap) {
                 window.location.href = '{{ url('/pmb/bayar') }}/' + targetOrderId;
                 return;
             }

             this.showSnapModal(targetToken);
         },

         showSnapModal(token) {
             const targetToken = token || this.snapToken;
             if (!targetToken) return;

             this.snapToken = targetToken;
             this.snapEmbedModalOpen = true;

             this.$nextTick(() => {
                 const container = document.getElementById('snap-container');
                 if (container) {
                     container.innerHTML = '';
                 }

                 const self = this;
                 if (window.snap && typeof window.snap.embed === 'function') {
                     try {
                         window.snap.embed(targetToken, {
                             embedId: 'snap-container',
                             onSuccess: function(result) {
                                 self.snapEmbedModalOpen = false;
                                 self.status = 'verified';
                                 setTimeout(() => window.location.reload(), 1500);
                             },
                             onPending: function(result) {
                                 self.startPolling();
                             },
                             onError: function(result) {
                                 alert('Pembayaran belum berhasil diselesaikan. Silakan coba kembali.');
                             },
                             onClose: function() {
                                 self.closeSnapModal();
                             }
                         });
                         return;
                     } catch (err) {
                         console.warn('Snap embed fallback to pay:', err);
                     }
                 }

                 if (window.snap && typeof window.snap.pay === 'function') {
                     self.snapEmbedModalOpen = false;
                     window.snap.pay(targetToken, {
                         onSuccess: function(result) {
                             self.status = 'verified';
                             setTimeout(() => window.location.reload(), 1500);
                         },
                         onPending: function(result) {
                             self.startPolling();
                         },
                         onError: function(result) {
                             alert('Pembayaran tidak berhasil diselesaikan. Silakan coba kembali.');
                         },
                         onClose: function() {
                             self.checkStatusOnce();
                         }
                     });
                 }
             });
         },

         closeSnapModal() {
             this.snapEmbedModalOpen = false;
             if (window.snap && typeof window.snap.hide === 'function') {
                 try { window.snap.hide(); } catch (e) {}
             }
             const container = document.getElementById('snap-container');
             if (container) {
                 container.innerHTML = '';
             }
             this.checkStatusOnce();
         },

         async handleAction(categoryOverride = null) {
             if (this.allItemsPaid) {
                 alert('Seluruh komponen biaya pembayaran sudah lunas terverifikasi sah!');
                 return;
             }

             if (!this.hasPayableSelection) {
                 alert('Silakan pilih minimal satu item tagihan pembayaran.');
                 return;
             }

             await this.payCategoryNow(categoryOverride || '{{ \App\Models\Transaksi::KATEGORI_PENDAFTARAN }}');
         },

         async payCategoryNow(cat = null) {
             const targetCat = cat || '{{ \App\Models\Transaksi::KATEGORI_PENDAFTARAN }}';
             this.activeCategory = targetCat;
             this.loading = true;

             const payload = {
                 category: targetCat,
                 kategori: targetCat,
                 payment_method: this.selectedMethod,
                 fresh: false
             };

             if (targetCat === '{{ \App\Models\Transaksi::KATEGORI_PENDAFTARAN }}') {
                 const orderedKeys = ['pendaftaran', 'perlengkapan', 'dpp', 'uang_gedung', 'ukt'];
                 const selectedKeys = orderedKeys.filter(k => {
                     if (!this.items[k] || this.paidItems[k]) return false;
                     return true;
                 });
                 if (selectedKeys.length > 0) {
                     payload.items = selectedKeys;
                 }
                 if (selectedKeys.includes('ukt') && this.selectedUktPeriod) {
                     payload.ukt_period = this.selectedUktPeriod;
                 }
                 if (this.allComponentsSelected && this.appliedVoucher && this.appliedVoucher.voucher_code) {
                     payload.voucher_code = this.appliedVoucher.voucher_code;
                 }
             }

             try {
                 const res = await fetch('{{ route('pmb.checkout', $prospek->id) }}', {
                     method: 'POST',
                     headers: {
                         'Content-Type': 'application/json',
                         'X-CSRF-TOKEN': '{{ csrf_token() }}',
                         'Accept': 'application/json'
                     },
                     body: JSON.stringify(payload)
                 });
                 const data = await res.json();
                 if (!res.ok || !data.success) {
                     if (res.status === 404) {
                         alert(data.message || 'Sesi data pendaftaran telah diperbarui. Halaman akan dimuat ulang.');
                         window.location.reload();
                         return;
                     }
                     throw new Error(data.message || 'Gagal memproses pembayaran.');
                 }

                 this.orderId = data.order_id;
                 if (data.voucher_settled) {
                     this.status = 'verified';
                     this.loading = false;
                     window.location.reload();
                     return;
                 }
                 this.status = 'pending';

                 if (this.selectedMethod === 'transfer_manual') {
                     this.loading = false;
                     this.manualModalOpen = true;
                     return;
                 }

                 this.snapToken = data.snap_token;
             } catch (e) {
                 alert(e.message || 'Terjadi kesalahan sistem saat memproses checkout.');
                 this.loading = false;
                 return;
             }

             this.loading = false;

             if (!window.snap) {
                 window.location.href = '{{ url('/pmb/bayar') }}/' + this.orderId;
                 return;
             }

             this.showSnapModal(this.snapToken);
         },

         startPolling() {
             if (this.pollingInterval) return;
             this.pollingInterval = setInterval(async () => {
                 await this.checkStatusOnce();
             }, 3500);
         },

         async checkStatusOnce() {
             if (!this.orderId) return;
             try {
                 const res = await fetch('{{ url('/pmb/pembayaran/status') }}/' + this.orderId, {
                     headers: { 'Accept': 'application/json' }
                 });
                 if (res.ok) {
                     const data = await res.json();
                     if (data.payment_status === 'verified') {
                         this.status = 'verified';
                         if (this.pollingInterval) clearInterval(this.pollingInterval);
                         window.location.reload();
                     }
                 }
             } catch (e) {}
         }
     }">

    <!-- =================================================================== -->
    <!-- HEADER PORTAL PEMBAYARAN                                           -->
    <!-- =================================================================== -->
    <div class="bg-white rounded-3xl p-6 sm:p-8 border border-slate-200/90 shadow-xs">
        <div class="text-center pb-4">
            <h1 class="text-2xl sm:text-3xl font-bold text-[#0b3d82] font-display tracking-tight">
                Pembayaran Pendaftaran PMB UCIC
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1 max-w-xl mx-auto">
                Kelola pembayaran Biaya Pendaftaran, Biaya Perlengkapan, DPP, Uang Gedung, dan UKT secara resmi, aman, dan terintegrasi.
            </p>
            <div class="w-28 h-1 bg-[#0b3d82] mx-auto rounded-full mt-3"></div>
        </div>

        <!-- Deadline & Info Pendaftar PMB Box -->
        <div class="bg-gradient-to-r from-sky-50 via-blue-50/50 to-sky-50 rounded-2xl p-4 sm:p-5 border border-sky-200 mt-4 shadow-2xs">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <!-- Info Pendaftar & Periode -->
                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-2xl bg-white text-[#0b3d82] flex items-center justify-center shrink-0 shadow-2xs border border-sky-200/80 mt-0.5">
                        <svg class="w-5 h-5 text-[#0b3d82]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div class="space-y-1">
                        <h3 class="font-bold text-slate-900 font-display text-sm sm:text-base">
                            Periode Pendaftaran & Pembayaran PMB
                        </h3>
                        <p class="text-xs text-slate-600 flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span>Pendaftar: <strong class="text-slate-900 font-semibold">{{ $prospek->name }}</strong></span>
                            <span class="text-slate-300">•</span>
                            <span>Program Studi: <strong class="text-slate-900 font-semibold">{{ $prodi ? (($prodi->jenjang ? $prodi->jenjang . ' ' : '') . $prodi->nama) : '-' }}</strong></span>
                        </p>
                    </div>
                </div>

                <!-- Kartu Nomor Registrasi Besar, Jelas & Sangat Menonjol -->
                <div class="shrink-0 self-stretch sm:self-auto flex items-center">
                    <div class="w-full sm:w-auto bg-white px-4 py-2.5 rounded-2xl border-2 border-[#0b3d82]/25 shadow-xs flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-[#0b3d82] text-white flex items-center justify-center shrink-0 shadow-xs">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/>
                            </svg>
                        </div>
                        <div>
                            <span class="block text-[10px] font-extrabold uppercase tracking-widest text-slate-400 leading-tight">No. Registrasi CAMABA</span>
                            <span class="block font-mono font-black text-base sm:text-lg text-[#0b3d82] tracking-wider leading-none mt-0.5">{{ $prospek->no_registrasi ?? '-' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- =================================================================== -->
    <!-- DETAIL CHECKOUT & KOMPONEN BIAYA                                    -->
    <!-- =================================================================== -->
    <div id="checkout-section" class="bg-white rounded-3xl p-6 sm:p-10 border border-slate-200/90 shadow-xs space-y-6">

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold text-slate-900 font-display">
                    Checkout Pembayaran
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">Konfirmasi komponen biaya dan metode transaksi pilihan Anda.</p>
            </div>
            <div class="text-right">
                <span class="text-xs text-slate-400 block font-medium">Total Pembayaran:</span>
                <span id="total-pembayaran-display"
                      class="text-xl font-bold font-display text-[#0b3d82]"
                      x-text="formatRupiah(total)">
                    Rp {{ number_format($initialTotal, 0, ',', '.') }}
                </span>
            </div>
        </div>

        <!-- Checklist 5 Komponen Biaya (Urutan: Pendaftaran, Perlengkapan, DPP, Uang Gedung, UKT) -->
        <div class="space-y-2.5 pt-2 border-t border-slate-100">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-bold text-slate-700 block mb-1">Rincian Komponen Biaya Pembayaran:</span>
                <span class="text-[11px] text-slate-400">Pilih komponen yang ingin dibayar</span>
            </div>

            <!-- 1. Biaya Pendaftaran -->
            <label class="flex items-center justify-between p-3 rounded-2xl border transition select-none"
                   :class="(paidItems.pendaftaran || waitingItems.pendaftaran) ? 'bg-slate-50/80 border-slate-200 cursor-not-allowed opacity-85' : 'border-slate-100 hover:bg-slate-50 cursor-pointer'"
                   @click="if (paidItems.pendaftaran || waitingItems.pendaftaran) { $event.preventDefault(); return false; }">
                <div class="flex items-center gap-3">
                    <input type="checkbox"
                           id="check-pendaftaran"
                           data-key="pendaftaran"
                           data-price="{{ $pricePendaftaran }}"
                           x-model="items.pendaftaran"
                           @change="onItemChange()"
                           :disabled="paidItems.pendaftaran || waitingItems.pendaftaran"
                           {{ (!empty($paidItems['pendaftaran']) || !empty($waitingItems['pendaftaran'])) ? 'disabled' : '' }}
                           {{ (!empty($initialItems['pendaftaran']) && empty($paidItems['pendaftaran']) && empty($waitingItems['pendaftaran'])) ? 'checked' : '' }}
                           class="fee-checkbox w-4 h-4 rounded border-slate-300 text-[#0b3d82] focus:ring-[#0b3d82] disabled:cursor-not-allowed disabled:checked:bg-[#0b3d82] disabled:checked:border-[#0b3d82] disabled:checked:text-[#0b3d82]">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-bold text-slate-900 block">Biaya Pendaftaran</span>
                            @if($pricePendaftaran <= 0)
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                    Gratis (Rp 0)
                                </span>
                            @else
                                <template x-if="paidItems.pendaftaran">
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                        <svg class="w-3 h-3 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                        Sudah Dibayar (Lunas)
                                    </span>
                                </template>
                                <template x-if="!paidItems.pendaftaran && waitingItems.pendaftaran">
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-full border border-blue-200">
                                        Sedang Menunggu Verifikasi CS/HM
                                    </span>
                                </template>
                            @endif
                            @if(!empty($paidItems['pendaftaran']) && $pricePendaftaran > 0)
                                <span x-show="!$data" class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                    ✓ Sudah Dibayar (Lunas)
                                </span>
                            @endif
                        </div>
                        <span class="text-[11px] text-slate-400">Formulir pendaftaran online & ujian seleksi (1x bayar)</span>
                    </div>
                </div>
                <div class="text-right shrink-0 ml-3">
                    <span class="text-sm font-bold text-slate-900" :class="paidItems.pendaftaran ? 'line-through text-slate-400' : ''">
                        {{ $pricePendaftaran <= 0 ? 'Rp 0 (Gratis)' : 'Rp ' . number_format($pricePendaftaran, 0, ',', '.') }}
                    </span>
                </div>
            </label>

            <!-- 2. Biaya Perlengkapan -->
            <label class="flex items-center justify-between p-3 rounded-2xl border transition select-none"
                   :class="isPerlengkapanDisabled() ? 'bg-slate-50/80 border-slate-200 cursor-not-allowed opacity-85' : 'border-slate-100 hover:bg-slate-50 cursor-pointer'"
                   @click="if (isPerlengkapanDisabled()) { $event.preventDefault(); return false; }">
                <div class="flex items-center gap-3">
                    <input type="checkbox"
                           id="check-perlengkapan"
                           data-key="perlengkapan"
                           data-price="{{ $pricePerlengkapan }}"
                           x-model="items.perlengkapan"
                           @change="onItemChange()"
                           :disabled="isPerlengkapanDisabled()"
                           {{ (!empty($paidItems['perlengkapan']) || !$pendaftaranSatisfied) ? 'disabled' : '' }}
                           {{ (!empty($initialItems['perlengkapan']) && empty($paidItems['perlengkapan']) && $pendaftaranSatisfied) ? 'checked' : '' }}
                           class="fee-checkbox w-4 h-4 rounded border-slate-300 text-[#0b3d82] focus:ring-[#0b3d82] disabled:cursor-not-allowed disabled:checked:bg-[#0b3d82] disabled:checked:border-[#0b3d82] disabled:checked:text-[#0b3d82]">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-semibold text-slate-800 block">Biaya Perlengkapan</span>
                            @if($pricePerlengkapan <= 0)
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                    Gratis (Rp 0)
                                </span>
                            @else
                                <template x-if="paidItems.perlengkapan">
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                        <svg class="w-3 h-3 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                        Sudah Dibayar (Lunas)
                                    </span>
                                </template>
                                <template x-if="!paidItems.perlengkapan && waitingItems.perlengkapan">
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-full border border-blue-200">
                                        Sedang Menunggu Verifikasi CS/HM
                                    </span>
                                </template>
                            @endif
                            @if(!empty($paidItems['perlengkapan']) && $pricePerlengkapan > 0)
                                <span x-show="!$data" class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                    ✓ Sudah Dibayar (Lunas)
                                </span>
                            @endif
                        </div>
                        <span class="text-[11px] text-slate-400">Jas almamater, atribut, dan paket perlengkapan mahasiswa (1x bayar)</span>
                        <template x-if="!paidItems.perlengkapan && prices.perlengkapan > 0 && !paidItems.pendaftaran && prices.pendaftaran > 0 && !items.pendaftaran">
                            <span class="text-[10px] text-amber-600 font-medium block mt-0.5">
                                • Centang Biaya Pendaftaran terlebih dahulu untuk memilih biaya ini
                            </span>
                        </template>
                    </div>
                </div>
                <div class="text-right shrink-0 ml-3">
                    <span class="text-sm font-semibold text-slate-700" :class="paidItems.perlengkapan ? 'line-through text-slate-400' : ''">
                        {{ $pricePerlengkapan <= 0 ? 'Rp 0 (Gratis)' : 'Rp ' . number_format($pricePerlengkapan, 0, ',', '.') }}
                    </span>
                </div>
            </label>

            <!-- 3. DPP -->
            <label class="flex items-center justify-between p-3 rounded-2xl border transition select-none"
                   :class="isDppDisabled() ? 'bg-slate-50/80 border-slate-200 cursor-not-allowed opacity-85' : 'border-slate-100 hover:bg-slate-50 cursor-pointer'"
                   @click="if (isDppDisabled()) { $event.preventDefault(); return false; }">
                <div class="flex items-center gap-3">
                    <input type="checkbox"
                           id="check-dpp"
                           data-key="dpp"
                           :data-price="prices.dpp"
                           data-price="{{ $priceDpp }}"
                           x-model="items.dpp"
                           @change="onItemChange()"
                           :disabled="isDppDisabled()"
                           {{ (!empty($paidItems['dpp']) || !$perlengkapanSatisfied) ? 'disabled' : '' }}
                           {{ (empty($paidItems['dpp']) && ($dppBeforeDiscount <= 0 || (!empty($initialItems['dpp']) && $perlengkapanSatisfied))) ? 'checked' : '' }}
                           class="fee-checkbox w-4 h-4 rounded border-slate-300 text-[#0b3d82] focus:ring-[#0b3d82] disabled:cursor-not-allowed disabled:bg-slate-200 disabled:border-slate-300 disabled:text-slate-400">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-semibold text-slate-800 block">DPP</span>
                            @if($dppBasePrice <= 0)
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                    Gratis (Rp 0)
                                </span>
                            @elseif(!empty($paidItems['dpp']))
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                    <svg class="w-3 h-3 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    Sudah Dibayar (Lunas)
                                </span>
                            @elseif(!empty($waitingItems['dpp']))
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-full border border-blue-200">
                                    Sedang Menunggu Verifikasi CS/HM
                                </span>
                            @endif
                        </div>
                        <span class="text-[11px] text-slate-400">
                            Dana Pengembangan Pendidikan (1x bayar)
                        </span>
                        <template x-if="!paidItems.dpp && prices.dpp > 0 && !paidItems.perlengkapan && prices.perlengkapan > 0 && !items.perlengkapan">
                            <span class="text-[10px] text-amber-600 font-medium block mt-0.5">
                                • Centang Biaya Perlengkapan terlebih dahulu untuk memilih biaya ini
                            </span>
                        </template>
                    </div>
                </div>
                <div class="text-right shrink-0 ml-3">
                    <span class="text-sm font-semibold text-slate-700" :class="paidItems.dpp ? 'line-through text-slate-400' : ''" x-text="dppBasePrice <= 0 ? 'Rp 0 (Gratis)' : formatRupiah(paidItems.dpp ? dppBasePrice : prices.dpp)">
                        {{ $dppBasePrice <= 0 ? 'Rp 0 (Gratis)' : 'Rp ' . number_format(!empty($paidItems['dpp']) ? $dppBasePrice : $priceDpp, 0, ',', '.') }}
                    </span>
                </div>
            </label>

                        <!-- 4. Uang Gedung -->
            <label class="flex items-center justify-between p-3 rounded-2xl border transition select-none"
                   :class="isUangGedungDisabled() ? 'bg-slate-50/80 border-slate-200 cursor-not-allowed opacity-85' : 'border-slate-100 hover:bg-slate-50 cursor-pointer'"
                   @click="if (isUangGedungDisabled()) { $event.preventDefault(); return false; }">
                <div class="flex items-center gap-3">
                    <input type="checkbox"
                           id="check-uang-gedung"
                           data-key="uang_gedung"
                           data-price="{{ $priceUangGedung }}"
                           x-model="items.uang_gedung"
                           @change="onItemChange()"
                           :disabled="isUangGedungDisabled()"
                           {{ (!empty($paidItems['uang_gedung']) || !$dppSatisfied) ? 'disabled' : '' }}
                           {{ (!empty($initialItems['uang_gedung']) && empty($paidItems['uang_gedung']) && $dppSatisfied) ? 'checked' : '' }}
                           class="fee-checkbox w-4 h-4 rounded border-slate-300 text-[#0b3d82] focus:ring-[#0b3d82] disabled:cursor-not-allowed disabled:checked:bg-[#0b3d82] disabled:checked:border-[#0b3d82] disabled:checked:text-[#0b3d82]">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-semibold text-slate-800 block">Uang Gedung</span>
                            @if($priceUangGedung <= 0)
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                    Gratis (Rp 0)
                                </span>
                            @elseif(!empty($paidItems['uang_gedung']))
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                    <svg class="w-3 h-3 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    Sudah Dibayar (Lunas)
                                </span>
                            @elseif(!empty($waitingItems['uang_gedung']))
                                <span class="inline-flex items-center gap-1 text-[10px] font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-full border border-blue-200">
                                    Sedang Menunggu Verifikasi CS/HM
                                </span>
                            @endif
                        </div>
                        <span class="text-[11px] text-slate-400">
                            Kontribusi pengembangan gedung & fasilitas kampus (1x bayar)
                        </span>
                        <template x-if="!paidItems.uang_gedung && prices.uang_gedung > 0 && !isDppSatisfied">
                            <span class="text-[10px] text-amber-600 font-medium block mt-0.5">
                                • Centang <span x-text="prices.dpp > 0 ? 'DPP' : (prices.perlengkapan > 0 ? 'Biaya Perlengkapan' : 'Biaya Pendaftaran')"></span> terlebih dahulu untuk memilih biaya ini
                            </span>
                        </template>
                    </div>
                </div>
                <div class="text-right shrink-0 ml-3">
                    <span class="text-sm font-semibold text-slate-700" :class="paidItems.uang_gedung ? 'line-through text-slate-400' : ''">
                        {{ $priceUangGedung <= 0 ? 'Rp 0 (Gratis)' : 'Rp ' . number_format($priceUangGedung, 0, ',', '.') }}
                    </span>
                </div>
            </label>

                        <!-- 5. UKT -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3 rounded-2xl border transition select-none"
                 :class="isUktDisabled() ? 'bg-slate-50/80 border-slate-200 opacity-85 cursor-not-allowed' : 'border-slate-100 hover:bg-slate-50'">
                <div class="flex items-start sm:items-center gap-3 flex-1 min-w-0">
                    <input type="checkbox"
                           id="check-ukt"
                           data-key="ukt"
                           :data-price="prices.ukt"
                           data-price="{{ $priceUkt }}"
                           x-model="items.ukt"
                           @change="onItemChange()"
                           :disabled="isUktDisabled()"
                           {{ (!empty($paidItems['ukt']) || !$uangGedungSatisfied) ? 'disabled' : '' }}
                           {{ (!empty($initialItems['ukt']) && empty($paidItems['ukt']) && $uangGedungSatisfied) ? 'checked' : '' }}
                           class="fee-checkbox w-4 h-4 mt-0.5 sm:mt-0 rounded border-slate-300 text-[#0b3d82] focus:ring-[#0b3d82] disabled:cursor-not-allowed disabled:checked:bg-[#0b3d82] disabled:checked:border-[#0b3d82] disabled:checked:text-[#0b3d82] shrink-0 cursor-pointer">
                    <div class="flex-1 min-w-0 space-y-1.5">
                        <label for="check-ukt"
                               :class="isUktDisabled() ? 'cursor-not-allowed' : 'cursor-pointer'"
                               class="block"
                               @click="if (isUktDisabled()) { $event.preventDefault(); return false; }">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="text-sm font-semibold text-slate-800 block">UKT</span>
                                @if($priceUkt <= 0)
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                        Tidak Aktif / Rp 0
                                    </span>
                                @elseif(!empty($paidItems['ukt']))
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                        <svg class="w-3 h-3 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                        Sudah Dibayar (Lunas)
                                    </span>
                                @elseif(!empty($waitingItems['ukt']))
                                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-full border border-blue-200">
                                        Sedang Menunggu Verifikasi CS/HM
                                    </span>
                                @endif
                            </div>
                            <span class="text-[11px] block text-slate-400">
                                Uang Kuliah Tunggal sesuai periode yang dipilih
                            </span>
                            <template x-if="!paidItems.ukt && prices.ukt > 0 && !isUangGedungSatisfied">
                                <span class="text-[10px] text-amber-600 font-medium block mt-0.5">
                                    • Centang <span x-text="prices.uang_gedung > 0 ? 'Uang Gedung' : (prices.dpp > 0 ? 'DPP' : (prices.perlengkapan > 0 ? 'Biaya Perlengkapan' : 'Biaya Pendaftaran'))"></span> terlebih dahulu untuk memilih biaya ini
                                </span>
                            </template>
                        </label>

                        @if(!empty($activeUktOptions))
                            <div class="relative max-w-xs sm:max-w-sm pt-1" @click.outside="uktDropdownOpen = false">
                                <!-- Hidden Native Select for Accessibility, Form Serialization, and Test Compatibility -->
                                <select id="select-ukt-period"
                                        x-model="selectedUktPeriod"
                                        @change="onUktPeriodChange()"
                                        :disabled="paidItems.ukt"
                                        {{ (!empty($paidItems['ukt'])) ? 'disabled' : '' }}
                                        class="sr-only"
                                        tabindex="-1"
                                        aria-hidden="true">
                                    @foreach($activeUktOptions as $uktKey => $uktOpt)
                                        <option value="{{ $uktKey }}" {{ $initialUktPeriod === $uktKey ? 'selected' : '' }}>
                                            {{ $uktOpt['label'] }} — Rp {{ number_format($uktOpt['nominal'], 0, ',', '.') }}
                                        </option>
                                    @endforeach
                                </select>

                                <!-- Custom Modern Dropdown Button -->
                                <button type="button"
                                        @click="if (!paidItems.ukt) uktDropdownOpen = !uktDropdownOpen"
                                        :disabled="paidItems.ukt"
                                        :class="{
                                            'border-[#0b3d82] ring-2 ring-blue-100 shadow-xs': uktDropdownOpen,
                                            'border-slate-200 hover:border-[#0b3d82]/60 hover:shadow-xs': !uktDropdownOpen && !paidItems.ukt,
                                            'opacity-60 cursor-not-allowed bg-slate-100/80 border-slate-200': paidItems.ukt
                                        }"
                                        class="w-full flex items-center justify-between gap-3 px-3 py-2 rounded-xl bg-white text-left transition-all duration-200 select-none cursor-pointer group focus:outline-none">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-7 h-7 rounded-lg bg-blue-50 text-[#0b3d82] flex items-center justify-center shrink-0 border border-blue-100/80 transition-colors group-hover:bg-[#0b3d82] group-hover:text-white">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                            </svg>
                                        </div>
                                        <div class="min-w-0">
                                            <span class="text-[10px] uppercase tracking-wider font-semibold text-slate-400 block leading-tight">Periode UKT</span>
                                            <span class="text-xs font-bold text-slate-800 truncate block"
                                                  x-text="uktOptions[selectedUktPeriod] ? uktOptions[selectedUktPeriod].label : 'Pilih Periode UKT'">
                                                {{ $activeUktOptions[$initialUktPeriod]['label'] ?? 'Pilih Periode UKT' }}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <span class="text-[11px] font-bold text-[#0b3d82] bg-blue-50/90 px-2 py-0.5 rounded-lg border border-blue-100"
                                              x-text="uktOptions[selectedUktPeriod] ? formatRupiah(uktOptions[selectedUktPeriod].nominal) : '-'">
                                            Rp {{ number_format($activeUktOptions[$initialUktPeriod]['nominal'] ?? 0, 0, ',', '.') }}
                                        </span>
                                        <svg class="w-4 h-4 text-slate-400 group-hover:text-[#0b3d82] transition-transform duration-200"
                                             :class="uktDropdownOpen ? 'rotate-180 text-[#0b3d82]' : ''"
                                             fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/>
                                        </svg>
                                    </div>
                                </button>

                                <!-- Dropdown Menu Popover with Slide & Fade Animation -->
                                <div x-show="uktDropdownOpen"
                                     x-cloak
                                     @keydown.escape.window="uktDropdownOpen = false"
                                     x-transition:enter="transition ease-out duration-200"
                                     x-transition:enter-start="opacity-0 translate-y-1.5 scale-95"
                                     x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                                     x-transition:leave="transition ease-in duration-150"
                                     x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                                     x-transition:leave-end="opacity-0 translate-y-1.5 scale-95"
                                     class="absolute left-0 mt-1.5 w-full sm:w-[350px] bg-white rounded-2xl shadow-xl border border-slate-200/90 py-1.5 z-40 overflow-hidden">
                                    <div class="px-3.5 py-1.5 flex items-center justify-between border-b border-slate-100 text-[11px] text-slate-400 font-medium bg-slate-50/50">
                                        <span>Pilih Periode Pembayaran UKT</span>
                                        <span class="text-[10px] text-blue-600 font-semibold bg-blue-50 px-1.5 py-0.5 rounded border border-blue-100">{{ count($activeUktOptions) }} Pilihan</span>
                                    </div>
                                    <div class="py-1 max-h-60 overflow-y-auto divide-y divide-slate-50">
                                        @foreach($activeUktOptions as $uktKey => $uktOpt)
                                            <button type="button"
                                                    @click="selectUktPeriod('{{ $uktKey }}')"
                                                    :class="selectedUktPeriod === '{{ $uktKey }}' ? 'bg-blue-50/70 text-[#0b3d82]' : 'text-slate-700 hover:bg-slate-50'"
                                                    class="w-full flex items-center justify-between px-3.5 py-2.5 text-xs text-left transition-all duration-150 group cursor-pointer">
                                                <div class="flex items-center gap-2.5">
                                                    <!-- Animated Radio indicator -->
                                                    <div class="w-4 h-4 rounded-full border flex items-center justify-center transition-all duration-200 shrink-0"
                                                         :class="selectedUktPeriod === '{{ $uktKey }}' ? 'border-[#0b3d82] bg-[#0b3d82]' : 'border-slate-300 group-hover:border-[#0b3d82]'">
                                                        <div class="w-1.5 h-1.5 rounded-full bg-white transition-transform duration-200"
                                                             :class="selectedUktPeriod === '{{ $uktKey }}' ? 'scale-100 opacity-100' : 'scale-0 opacity-0'"></div>
                                                    </div>
                                                    <span class="font-semibold transition-colors duration-150"
                                                          :class="selectedUktPeriod === '{{ $uktKey }}' ? 'text-[#0b3d82]' : 'text-slate-800 group-hover:text-slate-900'">
                                                        {{ $uktOpt['label'] }}
                                                    </span>
                                                </div>
                                                <div class="flex items-center gap-2 shrink-0">
                                                    <span class="font-bold text-xs px-2 py-0.5 rounded-md transition-colors"
                                                          :class="selectedUktPeriod === '{{ $uktKey }}' ? 'text-[#0b3d82] bg-white border border-blue-200 shadow-2xs' : 'text-slate-600 bg-slate-50 border border-slate-100 group-hover:bg-white'">
                                                        Rp {{ number_format($uktOpt['nominal'], 0, ',', '.') }}
                                                    </span>
                                                    <template x-if="selectedUktPeriod === '{{ $uktKey }}'">
                                                        <svg class="w-4 h-4 text-[#0b3d82]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                                        </svg>
                                                    </template>
                                                </div>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
                <div class="text-right shrink-0 ml-3">
                    <span class="text-sm font-semibold text-slate-700"
                          :class="paidItems.ukt ? 'line-through text-slate-400' : ''"
                          x-text="prices.ukt <= 0 ? 'Rp 0 (Gratis)' : formatRupiah(prices.ukt)">
                        {{ $priceUkt <= 0 ? 'Rp 0 (Gratis)' : 'Rp ' . number_format($priceUkt, 0, ',', '.') }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Section: Input Voucher Diskon (HANYA MUNCUL KETIKA SELURUH 5 KOMPONEN TERPILIH - POSISI DI BAWAH UKT) -->
        <div id="voucher-input-section"
             x-show="allComponentsSelected"
             x-cloak
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 transform -translate-y-2"
             x-transition:enter-end="opacity-100 transform translate-y-0"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 transform translate-y-0"
             x-transition:leave-end="opacity-0 transform -translate-y-2"
             class="pt-4 border-t border-slate-100 space-y-3">
            <div class="p-4 sm:p-5 rounded-2xl border border-blue-200/80 bg-gradient-to-br from-blue-50/60 via-white to-emerald-50/30 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-xl bg-blue-100 text-[#0b3d82] flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-xs sm:text-sm font-extrabold text-slate-900 font-display">Voucher Potongan Biaya</h4>
                            <p class="text-[11px] text-slate-500">Masukkan kode voucher resmi PMB UCIC untuk potongan biaya pendaftaran langsung.</p>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                    <input type="text"
                           id="voucher-code-input"
                           x-model="voucherCodeInput"
                           @keydown.enter.prevent="applyVoucher()"
                           placeholder="Masukkan kode voucher "
                           class="flex-1 px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs font-bold uppercase tracking-wider text-slate-800 placeholder-slate-400 focus:border-[#0b3d82] focus:ring-2 focus:ring-blue-100 outline-none transition">
                    <button type="button"
                            id="btn-gunakan-voucher"
                            @click="applyVoucher()"
                            :disabled="voucherLoading"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold bg-[#0b3d82] hover:bg-[#082a5c] text-white shadow-2xs transition cursor-pointer disabled:opacity-60 shrink-0">
                        <span x-text="voucherLoading ? 'Memeriksa...' : 'Gunakan Voucher'">Gunakan Voucher</span>
                    </button>
                </div>

                {{-- Notifikasi Validasi Voucher --}}
                <template x-if="voucherMessage">
                    <div class="px-3.5 py-2 rounded-xl border text-xs font-semibold flex items-center gap-2"
                         :class="voucherMessageType === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-700'">
                        <span x-text="voucherMessage"></span>
                    </div>
                </template>

                {{-- Rincian Potongan Voucher Aktif --}}
                <template x-if="appliedVoucher">
                    <div id="voucher-applied-summary" class="p-3.5 rounded-xl bg-white border border-emerald-200 shadow-2xs space-y-2 text-xs">
                        <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-100">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="px-2 py-0.5 rounded-md font-mono font-extrabold text-[11px] bg-emerald-100 text-emerald-800 border border-emerald-200" x-text="appliedVoucher.voucher_code"></span>
                                <template x-if="appliedVoucher.voucher_name">
                                    <span class="text-[11px] font-bold text-slate-700" x-text="appliedVoucher.voucher_name"></span>
                                </template>
                                <span class="text-[11px] font-bold text-emerald-700" x-text="'Potongan ' + formatRupiah(appliedVoucher.discount_amount)"></span>
                            </div>
                            <template x-if="appliedVoucher.status === 'applied'">
                                <button type="button"
                                        @click="removeAppliedVoucher()"
                                        :disabled="voucherLoading"
                                        class="text-[11px] font-bold text-rose-600 hover:text-rose-800 hover:underline cursor-pointer">
                                    Batalkan Voucher
                                </button>
                            </template>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 pt-0.5 text-[11px]">
                            <div>
                                <span class="text-slate-400 block">Kode Voucher</span>
                                <strong class="text-slate-800 font-mono" x-text="appliedVoucher.voucher_code"></strong>
                            </div>
                            <div>
                                <span class="text-slate-400 block">Nominal Potongan</span>
                                <strong class="text-emerald-700" x-text="'- ' + formatRupiah(appliedVoucher.discount_amount)"></strong>
                            </div>
                            <div>
                                <span class="text-slate-400 block">Status Voucher</span>
                                <strong class="text-[#0b3d82] uppercase" x-text="appliedVoucher.status === 'applied' ? 'Aktif Digunakan' : appliedVoucher.status"></strong>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- Section: Pilih Metode Pembayaran -->
        <div class="pt-4 border-t border-slate-100">
            <h3 class="text-sm font-bold text-slate-900 font-display mb-3">
                Pilih Metode Pembayaran
            </h3>

            @if(!$isOnlineMethodActive && $offlinePaymentMethods->isEmpty())
                <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-800">
                    Saat ini seluruh metode pembayaran sedang dinonaktifkan sementara oleh Admin PMB. Silakan hubungi Sekretariat PMB UCIC untuk bantuan lebih lanjut.
                </div>
            @endif

            <div class="space-y-3">
                @if($isOnlineMethodActive)
                <!-- Option 1: Pembayaran Online -->
                <label class="block p-4 sm:p-5 rounded-2xl border transition cursor-pointer"
                       :class="selectedMethod === 'online' ? 'border-[#0b3d82] bg-blue-50/20 ring-1 ring-[#0b3d82]' : 'border-slate-200 hover:border-slate-300 bg-white'">
                    <div class="flex items-start gap-3.5">
                        <input type="radio"
                               name="payment_method"
                               value="online"
                               x-model="selectedMethod"
                               class="w-4 h-4 mt-0.5 text-[#0b3d82] focus:ring-[#0b3d82] border-slate-300 cursor-pointer">
                        <div class="space-y-1 w-full">
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-bold text-slate-900 block font-display">
                                    Pembayaran Online (Otomatis)
                                </span>
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-blue-50 text-[#0b3d82] border border-blue-200">
                                    Verifikasi Otomatis
                                </span>
                            </div>
                            <p class="text-xs text-slate-500 leading-relaxed">
                                @php
                                    $activeBankNames = $bankAccounts->map(function($b) {
                                        return preg_replace('/^(Bank|PT\.?\s*Bank)\s+/i', '', $b->bank_name);
                                    })->unique()->values();
                                    $vaListText = $activeBankNames->isNotEmpty() 
                                        ? $activeBankNames->implode(', ') 
                                        : 'Rekening Bank Resmi';
                                @endphp
                                Pembayaran terverifikasi otomatis via Virtual Account ({{ $vaListText }}).
                            </p>
                            <div class="pt-2 flex flex-wrap items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-[#0b3d82] text-white shadow-2xs flex items-center gap-1">
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                    Pembayaran Online
                                </span>

                                @forelse($bankAccounts as $bank)
                                    @php
                                        $cleanBankName = preg_replace('/^(Bank|PT\.?\s*Bank)\s+/i', '', $bank->bank_name);
                                    @endphp
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-blue-50 text-[#0b3d82] border border-blue-200 flex items-center gap-1">
                                        <svg class="w-2.5 h-2.5 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                        {{ $cleanBankName }} VA
                                    </span>
                                @empty
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-medium bg-slate-100 text-slate-500">
                                        Belum ada rekening aktif di Admin
                                    </span>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </label>
                @endif

                @foreach($offlinePaymentMethods as $offMethod)
                <div class="p-4 sm:p-5 rounded-2xl border transition"
                     :class="selectedMethod === '{{ $offMethod->code }}' ? 'border-[#0b3d82] bg-blue-50/20 ring-1 ring-[#0b3d82]' : 'border-slate-200 hover:border-slate-300 bg-white'">
                    <label class="flex items-start gap-3.5 cursor-pointer">
                        <input type="radio"
                               name="payment_method"
                               value="{{ $offMethod->code }}"
                               x-model="selectedMethod"
                               @change="selectedOfflineCode = '{{ $offMethod->code }}'"
                               class="w-4 h-4 mt-0.5 text-[#0b3d82] focus:ring-[#0b3d82] border-slate-300 cursor-pointer">
                        <div class="space-y-1 w-full">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-bold text-slate-900 block font-display">{{ $offMethod->name }}</span>
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 shrink-0">Verifikasi CS / HM</span>
                            </div>
                            <p class="text-xs text-slate-500 leading-relaxed">{{ $offMethod->description ?: 'Lakukan pembayaran lalu ajukan verifikasi untuk diproses oleh tim CS / HM.' }}</p>
                            @if($offMethod->institution_name)
                                <p class="text-[11px] text-slate-600 font-medium">Penerima: <strong>{{ $offMethod->institution_name }}</strong></p>
                            @endif
                        </div>
                    </label>
                    <div x-show="selectedMethod === '{{ $offMethod->code }}'" x-cloak class="mt-4 pt-4 border-t border-slate-200/80 space-y-4">
                        @if($offMethod->instructions)
                            <div class="p-3 rounded-xl bg-blue-50/70 border border-blue-200 text-xs text-[#0b3d82]"><strong>Petunjuk:</strong> {{ $offMethod->instructions }}</div>
                        @endif
                        @if($offMethod->code === \App\Models\PaymentMethod::CODE_BANK_TRANSFER)
                            <div class="space-y-2">
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-bold text-slate-800">Pilih Rekening Bank Tujuan (Aktif):</p>
                                    <span class="text-[10px] text-slate-500">{{ $bankAccounts->count() }} Rekening Aktif</span>
                                </div>
                                @forelse($bankAccounts as $bank)
                                    <div class="bg-white p-3.5 rounded-2xl border transition text-xs space-y-2" :class="String(offlineBankId) === '{{ $bank->id }}' ? 'border-[#0b3d82] ring-1 ring-[#0b3d82]' : 'border-slate-200'">
                                        <div class="flex items-center justify-between gap-2">
                                            <label class="flex items-center gap-2.5 cursor-pointer">
                                                <input type="radio" name="bank_choice" value="{{ $bank->id }}" x-model="offlineBankId" class="text-[#0b3d82]">
                                                <div>
                                                    <span class="font-extrabold text-slate-900 block text-xs">{{ $bank->bank_name }}</span>
                                                    <span class="text-slate-500 text-[11px]">A/N: <strong class="text-slate-800">{{ $bank->account_name }}</strong></span>
                                                </div>
                                            </label>
                                            <button type="button" @click="copyText('{{ $bank->account_number }}', 'opt2_{{ $bank->id }}')" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer">
                                                <span x-text="copiedId === 'opt2_{{ $bank->id }}' ? 'Tersalin!' : '{{ $bank->account_number }} (Salin)'"></span>
                                            </button>
                                        </div>
                                    </div>
                                @empty
                                    <div class="p-3 bg-amber-50 rounded-xl border border-amber-200 text-xs text-amber-800">Belum ada rekening bank aktif.</div>
                                @endforelse
                            </div>
                        @endif
                        @php
                            $methodRequiresProof = (bool) $offMethod->requires_proof || $offMethod->code === \App\Models\PaymentMethod::CODE_BANK_TRANSFER;
                        @endphp
                        <form action="{{ route('pmb.akun.pembayaran.offline') }}" method="POST" @if($methodRequiresProof) enctype="multipart/form-data" @endif class="bg-white p-4 rounded-2xl border border-slate-200 space-y-3 text-xs">
                            @csrf
                            <input type="hidden" name="payment_method_code" value="{{ $offMethod->code }}">
                            <input type="hidden" name="bank_account_id" :value="offlineBankId">
                            <input type="hidden" name="ukt_period" :value="selectedUktPeriod">
                            <template x-for="k in ['pendaftaran','perlengkapan','dpp','uang_gedung','ukt'].filter(key => items[key] && !paidItems[key])" :key="k">
                                <input type="hidden" name="items[]" :value="k">
                            </template>
                            @if($methodRequiresProof)
                                <div class="font-bold text-slate-900">Unggah Bukti Transfer ({{ $offMethod->name }})</div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">File Bukti Transfer (JPG, PNG, PDF maks 5MB) <span class="text-rose-500">*</span></label>
                                    <input type="file" name="bukti_pembayaran" accept=".jpg,.jpeg,.png,.pdf" required class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-[#0b3d82] file:font-semibold">
                                </div>
                            @else
                                <div class="font-bold text-slate-900">Ajukan Verifikasi Pembayaran ({{ $offMethod->name }})</div>
                                <p class="text-[11px] text-slate-500">Pembayaran offline di kasir tidak perlu mengunggah file bukti bayar. Setelah Anda mengajukan, tim CS / HM akan memverifikasi pembayaran melalui sistem dan mengirimkan bukti pembayaran resmi ke email Anda.</p>
                            @endif
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Catatan Pembayaran (Opsional)</label>
                                <input type="text" name="catatan_pembayar" placeholder="Contoh: Transfer dari rekening a.n Budi / Bayar tunai di kasir..." class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                            </div>
                            <button type="submit" :disabled="!hasPayableSelection" class="w-full py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 text-white font-bold text-xs shadow-xs transition cursor-pointer">
                                {{ $methodRequiresProof ? 'Kirim Bukti Pembayaran' : 'Ajukan Verifikasi Pembayaran' }} (<span x-text="formatRupiah(total)"></span>)
                            </button>
                        </form>
                    </div>
                </div>
                @endforeach

                @if(false)
                <!-- Legacy placeholder disabled -->
                <label class="hidden"
                       :class="selectedMethod === 'transfer_manual' ? 'border-[#0b3d82] bg-blue-50/20 ring-1 ring-[#0b3d82]' : 'border-slate-200 hover:border-slate-300 bg-white'">
                    <div class="flex items-start gap-3.5">
                        <input type="radio"
                               name="payment_method"
                               value="transfer_manual"
                               x-model="selectedMethod"
                               class="w-4 h-4 mt-0.5 text-[#0b3d82] focus:ring-[#0b3d82] border-slate-300 cursor-pointer">
                        <div class="space-y-1 w-full">
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-bold text-slate-900 block font-display">
                                    Transfer Manual ke Rekening Bank Kampus
                                </span>
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700">Verifikasi CS</span>
                            </div>
                            <p class="text-xs text-slate-500 leading-relaxed">
                                Transfer manual via ATM/M-Banking langsung ke rekening resmi yayasan/universitas.
                            </p>

                            <!-- Daftar Rekening Aktif dari Database (UI Selaras Master Rekening Bank Admin) -->
                            <div x-show="selectedMethod === 'transfer_manual'" x-cloak class="pt-3 space-y-2 mt-2">
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-bold text-slate-800">Daftar Rekening Resmi PMB UCIC (Aktif):</p>
                                    <span class="text-[10px] text-slate-500">{{ $bankAccounts->count() }} Rekening Terdaftar</span>
                                </div>
                                
                                @forelse($bankAccounts as $bank)
                                    <div class="bg-white p-3.5 rounded-2xl border border-slate-200 shadow-2xs hover:border-blue-300 transition text-xs space-y-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-2.5">
                                                <div class="w-8 h-8 rounded-xl bg-purple-50 text-purple-700 flex items-center justify-center font-bold text-[11px] border border-purple-100 shrink-0">
                                                    {{ strtoupper(substr($bank->bank_name, 0, 3)) }}
                                                </div>
                                                <div>
                                                    <span class="font-extrabold text-slate-900 block text-xs">{{ $bank->bank_name }}</span>
                                                    <span class="text-slate-500 text-[11px]">A/N: <strong class="text-slate-800">{{ $bank->account_name }}</strong></span>
                                                </div>
                                            </div>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">
                                                Aktif
                                            </span>
                                        </div>

                                        <div class="flex items-center justify-between bg-slate-50/90 px-3 py-2 rounded-xl border border-slate-100">
                                            <span class="text-[#0b3d82] font-mono font-bold text-sm tracking-wide select-all">{{ $bank->account_number }}</span>
                                            <button 
                                                type="button" 
                                                @click="copyText('{{ $bank->account_number }}', 'opt2_{{ $bank->id }}')" 
                                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition flex items-center gap-1 cursor-pointer"
                                                :class="copiedId === 'opt2_{{ $bank->id }}' ? 'bg-emerald-600 text-white' : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 shadow-2xs'"
                                                title="Salin nomor rekening"
                                            >
                                                <template x-if="copiedId === 'opt2_{{ $bank->id }}'">
                                                    <span class="flex items-center gap-1">
                                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                                        Tersalin!
                                                    </span>
                                                </template>
                                                <template x-if="copiedId !== 'opt2_{{ $bank->id }}'">
                                                    <span class="flex items-center gap-1">
                                                        <svg class="w-3 h-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                                        Salin
                                                    </span>
                                                </template>
                                            </button>
                                        </div>

                                        @if($bank->notes)
                                            <p class="text-[10px] text-slate-400 pl-1">{{ $bank->notes }}</p>
                                        @endif
                                    </div>
                                @empty
                                    <div class="p-3 bg-amber-50 rounded-xl border border-amber-200 text-xs text-amber-800">
                                        Belum ada rekening bank yang diaktifkan oleh Admin PMB. Silakan gunakan metode online atau hubungi helpdesk PMB.
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </label>
                @endif
            </div>
        </div>

        <!-- Ringkasan Rincian Pembayaran (Subtotal, Diskon Voucher, Total Akhir) -->
        <div class="pt-4 border-t border-slate-100 space-y-2 text-xs">
            <div class="flex justify-between items-center text-slate-600">
                <span>Subtotal Komponen Biaya:</span>
                <span class="font-semibold text-slate-800" x-text="formatRupiah(subtotal)"></span>
            </div>
            <template x-if="allComponentsSelected && appliedVoucher && voucherDiscount > 0">
                <div class="flex justify-between items-center text-emerald-700 font-medium">
                    <span class="flex items-center gap-1">
                        <span>Potongan Voucher (<strong class="font-mono" x-text="appliedVoucher.voucher_code"></strong>):</span>
                    </span>
                    <span class="font-bold" x-text="'- ' + formatRupiah(voucherDiscount)"></span>
                </div>
            </template>
            <div class="flex justify-between items-center pt-2 border-t border-slate-200 text-sm">
                <span class="font-bold text-slate-800">Total Pembayaran Akhir:</span>
                <span class="text-lg font-bold font-display text-[#0b3d82]" x-text="formatRupiah(total)"></span>
            </div>
        </div>

        <!-- Tombol Aksi Pembayaran -->
        <div class="pt-4 border-t border-slate-100">
            <template x-if="allItemsPaid">
                <button type="button" disabled
                        class="w-full py-4 px-6 rounded-2xl font-bold text-sm text-white bg-emerald-600 transition flex items-center justify-center gap-2 cursor-not-allowed shadow-xs">
                    <svg class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                    </svg>
                    <span>Seluruh Komponen Biaya Sudah Lunas Terverifikasi &rarr;</span>
                </button>
            </template>

            <template x-if="!allItemsPaid && selectedMethod === 'online'">
                <button type="button"
                        id="btn-lanjut-bayar"
                        @click="handleAction()"
                        :disabled="loading || !hasPayableSelection"
                        class="w-full py-4 px-6 rounded-2xl font-bold text-sm transition flex items-center justify-center gap-2 cursor-pointer shadow-sm"
                        :class="!hasPayableSelection ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-[#0b3d82] hover:bg-[#082a5c] text-white active:scale-[0.99]'">
                    <svg x-show="loading" x-cloak class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span id="btn-lanjut-bayar-text" x-text="loading ? 'Memproses Pembayaran...' : (!hasPayableSelection ? 'Pilih minimal 1 komponen biaya' : (canZeroVoucherCheckout && total === 0 ? 'Konfirmasi Pembayaran (Voucher 100%)' : ('Lanjutkan Pembayaran Online - ' + formatRupiah(total))))">
                        Lanjutkan Pembayaran Online - Rp {{ number_format($initialTotal, 0, ',', '.') }}
                    </span>
                </button>
            </template>

            <!-- Order info & security notice -->
            <div class="mt-4 flex flex-col sm:flex-row sm:items-center justify-between text-xs text-slate-500 gap-2">
                <div class="flex items-center gap-2 flex-wrap">
                    <span>Order ID Aktif: <strong class="text-slate-800" x-text="orderId || '-'">{{ $transaksi?->order_id ?? '-' }}</strong></span>
                    <template x-if="status !== 'verified' && snapToken">
                        <button type="button"
                                @click="openSnapPay(snapToken, orderId)"
                                class="text-xs font-bold text-[#0b3d82] hover:underline cursor-pointer inline-flex items-center gap-1 bg-blue-50 px-2 py-0.5 rounded-md border border-blue-200">
                            <svg class="w-3.5 h-3.5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                            </svg>
                            <span>Buka Form Bayar</span>
                        </button>
                    </template>
                </div>
                <span class="inline-flex items-center gap-1.5 text-blue-700 font-semibold">
                    <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                    <span>Terhubung Resmi dengan Sistem Pembayaran Online PMB UCIC</span>
                </span>
            </div>
        </div>

    </div>

    <!-- =================================================================== -->
    <!-- 3. KARTU RIWAYAT TRANSAKSI LENGKAP                                 -->
    <!-- =================================================================== -->
    <div class="bg-white rounded-3xl p-6 sm:p-10 border border-slate-200/90 shadow-xs">
        <div class="flex items-center justify-between pb-4 border-b border-slate-100">
            <div>
                <h2 class="text-xl font-bold text-[#0b3d82] font-display tracking-tight">
                    Riwayat Pembayaran PMB
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">Catatan seluruh transaksi yang terhubung dengan akun Anda</p>
            </div>
            <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-slate-100 text-slate-600">
                {{ $riwayatTransaksi->count() }} Transaksi Tercatat
            </span>
        </div>

        @if($riwayatTransaksi->isEmpty())
            <div class="py-12 text-center text-slate-500 text-sm">
                <svg class="w-10 h-10 mx-auto text-slate-300 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                Belum ada riwayat pembayaran yang tercatat.
            </div>
        @else
            <div class="divide-y divide-slate-100">
                @foreach($riwayatTransaksi as $tx)
                    <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-bold text-slate-900 text-sm block font-display">
                                    {{ $tx->display_title }}
                                </span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-blue-50 text-[#0b3d82]">
                                    {{ $tx->display_badge_label }}
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-slate-500 text-[11px]">
                                <span>Order ID: <strong class="text-slate-800 font-mono">{{ $tx->order_id ?: ('TRX-' . $tx->id) }}</strong></span>
                                <span>•</span>
                                <span>{{ $tx->created_at->format('d M Y, H:i') }} WIB</span>
                                <span>•</span>
                                <span>Metode: <strong class="text-slate-700">{{ $tx->metode_detail }}</strong></span>
                            </div>
                        </div>

                        <div class="sm:text-right shrink-0">
                            <span class="font-bold text-slate-900 block font-display text-base">
                                Rp {{ number_format($tx->nominal, 0, ',', '.') }}
                            </span>
                            <div class="mt-1">
                                @if($tx->payment_status === \App\Models\Transaksi::STATUS_VERIFIED)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">
                                        <svg class="w-3 h-3 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                        </svg>
                                        <span>Lunas (Terverifikasi)</span>
                                    </span>
                                @elseif($tx->payment_status === \App\Models\Transaksi::STATUS_WAITING_VERIFICATION)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800">
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500 animate-pulse"></span>
                                        <span>Menunggu Verifikasi</span>
                                    </span>
                                @elseif($tx->payment_status === \App\Models\Transaksi::STATUS_REJECTED)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800">
                                        Ditolak / Gagal
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                        <span>Menunggu Pembayaran</span>
                                    </span>
                                @endif
                            </div>

                            @if($tx->payment_proof_path)
                                <div class="mt-1.5">
                                    <a href="{{ route('pmb.pembayaran.proof', $tx->id) }}" target="_blank" class="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:underline">
                                        Lihat Bukti Pembayaran
                                    </a>
                                </div>
                            @endif

                            @if($tx->snapshot_bank_name || $tx->snapshot_account_number)
                                <div class="mt-1 text-[10px] text-slate-500">
                                    Tujuan: {{ $tx->snapshot_bank_name }} ({{ $tx->snapshot_account_number }})
                                </div>
                            @endif

                            @if($tx->payment_status === \App\Models\Transaksi::STATUS_REJECTED && $tx->rejection_reason)
                                <div class="mt-1 text-[10px] text-rose-600 font-medium">
                                    Alasan: {{ $tx->rejection_reason }}
                                </div>
                            @endif

                            @if($tx->payment_status !== \App\Models\Transaksi::STATUS_VERIFIED && $tx->payment_status !== \App\Models\Transaksi::STATUS_REJECTED)
                                <div class="mt-2.5 flex flex-wrap sm:justify-end items-center gap-1.5">
                                    <button type="button"
                                            @click="payCategoryNow('{{ $tx->kategori ?: $tx->jenis }}')"
                                            class="px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-[#0b3d82] hover:bg-[#082a5c] transition cursor-pointer flex items-center gap-1 shadow-2xs">
                                        <svg class="w-3.5 h-3.5 text-amber-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                        </svg>
                                        <span>Bayar Sekarang</span>
                                    </button>

                                    <button type="button"
                                            @click="openDetailPending({
                                                id: {{ $tx->id }},
                                                orderId: '{{ $tx->order_id ?: ('TRX-' . $tx->id) }}',
                                                kategori: '{{ $tx->kategori ?? 'Pendaftaran' }}',
                                                detail: '{{ addslashes($tx->detail_pembayaran ?: ($tx->kategori ?: 'Biaya PMB')) }}',
                                                nominal: {{ (int) $tx->nominal }},
                                                nominalFormatted: 'Rp {{ number_format($tx->nominal, 0, ',', '.') }}',
                                                tanggal: '{{ $tx->created_at->format('d M Y, H:i') }} WIB',
                                                metode: '{{ $tx->metode_detail ?: ($tx->metode_pembayaran ?: 'Online / Transfer Bank') }}',
                                                snapToken: '{{ $tx->snap_token ?? '' }}'
                                            })"
                                            class="px-2.5 py-1.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 transition cursor-pointer flex items-center gap-1">
                                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                        </svg>
                                        <span>Lihat Rekening</span>
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Modal Snap Embed: Form Pembayaran Proporsional, Luas & Rapi (Anti-Memanjang) -->
    <div x-show="snapEmbedModalOpen" x-cloak 
         class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6 bg-slate-900/60 backdrop-blur-xs transition-opacity"
         style="z-index: 99999;">
        <div class="bg-white rounded-3xl max-w-xl w-full shadow-2xl border border-slate-200 overflow-hidden flex flex-col my-auto transition-all"
             style="max-height: 92vh;"
             @click.away="closeSnapModal()">
            <!-- Top Bar Dialog -->
            <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-100 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-blue-100 text-[#0b3d82] flex items-center justify-center font-bold text-xs">
                        PMB
                    </div>
                    <div>
                        <h4 class="text-xs font-bold text-slate-900 font-display">Pilih Metode Pembayaran UCIC</h4>
                        <p class="text-[10px] text-slate-500">Virtual Account (BCA, Mandiri, BNI, BRI), QRIS, GoPay & Kartu Kredit</p>
                    </div>
                </div>
                <button type="button" 
                        @click="closeSnapModal()" 
                        class="w-8 h-8 rounded-full bg-slate-200/70 hover:bg-slate-300 text-slate-600 hover:text-slate-900 flex items-center justify-center text-sm font-bold transition cursor-pointer"
                        title="Tutup Form">
                    ✕
                </button>
            </div>

            <!-- Snap Embed Container -->
            <div class="p-2 sm:p-4 bg-white flex justify-center overflow-y-auto" style="min-height: 560px;">
                <div id="snap-container" class="w-full max-w-lg min-h-[560px]"></div>
            </div>
        </div>
    </div>

    <!-- Modal Konfirmasi Transfer Manual (Dynamic Bank Accounts dari Database) -->
    <div x-show="manualModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-xl space-y-4" @click.away="manualModalOpen = false">
            <div class="text-center">
                <div class="w-12 h-12 rounded-2xl bg-blue-100 text-[#0b3d82] flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                </div>
                <h3 class="text-lg font-bold text-slate-900 font-display">Instruksi Transfer Manual</h3>
                <p class="text-xs text-slate-500 mt-1">Silakan transfer nominal tagihan ke salah satu rekening resmi kampus UCIC berikut:</p>
            </div>

            <div class="space-y-2.5 max-h-64 overflow-y-auto pr-1">
                @forelse($bankAccounts as $bank)
                    <div class="bg-white p-3.5 rounded-2xl border border-slate-200 shadow-2xs space-y-2 text-xs">
                        <div class="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-100">
                            <div class="flex items-center gap-2">
                                <div class="w-7 h-7 rounded-lg bg-purple-50 text-purple-700 flex items-center justify-center font-bold text-[10px] border border-purple-100 shrink-0">
                                    {{ strtoupper(substr($bank->bank_name, 0, 3)) }}
                                </div>
                                <strong class="text-slate-900 font-bold text-xs">{{ $bank->bank_name }}</strong>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                Rekening Aktif
                            </span>
                        </div>

                        <div class="flex items-center justify-between bg-slate-50 px-3 py-2 rounded-xl border border-slate-100">
                            <div>
                                <span class="text-[10px] text-slate-400 block uppercase tracking-wider font-semibold">Nomor Rekening</span>
                                <strong class="text-[#0b3d82] font-mono font-bold text-sm select-all">{{ $bank->account_number }}</strong>
                            </div>
                            <button 
                                type="button" 
                                @click="copyText('{{ $bank->account_number }}', 'modal_{{ $bank->id }}')" 
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition flex items-center gap-1 cursor-pointer"
                                :class="copiedId === 'modal_{{ $bank->id }}' ? 'bg-emerald-600 text-white' : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 shadow-2xs'"
                                title="Salin nomor rekening"
                            >
                                <template x-if="copiedId === 'modal_{{ $bank->id }}'">
                                    <span class="flex items-center gap-1">
                                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                        Tersalin!
                                    </span>
                                </template>
                                <template x-if="copiedId !== 'modal_{{ $bank->id }}'">
                                    <span class="flex items-center gap-1">
                                        <svg class="w-3 h-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        Salin
                                    </span>
                                </template>
                            </button>
                        </div>

                        <div class="flex justify-between items-center text-[11px] pt-0.5">
                            <span class="text-slate-500">Atas Nama:</span>
                            <strong class="text-slate-800 font-semibold">{{ $bank->account_name }}</strong>
                        </div>
                        @if($bank->notes)
                            <p class="text-[10px] text-slate-400 pt-1 border-t border-slate-100">{{ $bank->notes }}</p>
                        @endif
                    </div>
                @empty
                    <div class="p-4 bg-amber-50 rounded-2xl border border-amber-200 text-xs text-amber-800 text-center">
                        Belum ada data rekening bank resmi yang aktif. Silakan hubungi admin PMB.
                    </div>
                @endforelse
            </div>

            <div class="bg-blue-50 p-3 rounded-xl border border-blue-200 text-xs text-[#0b3d82] flex justify-between items-center">
                <span>Nominal yang Harus Ditransfer:</span>
                <strong class="text-base font-bold" x-text="formatRupiah(total)"></strong>
            </div>

            <p class="text-[11px] text-slate-500 text-center">
                Setelah transfer berhasil, kirimkan bukti transfer ke WhatsApp resmi Admin PMB untuk diverifikasi oleh staf CS.
            </p>

            <div class="flex items-center gap-2 pt-2">
                <button type="button" @click="manualModalOpen = false; window.location.reload();" class="flex-1 py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">
                    Tutup
                </button>
                <a :href="'https://api.whatsapp.com/send/?phone=6281216700519&text=Halo%20Admin%20PMB%20UCIC%2C%20saya%20sudah%20transfer%20manual%20sebesar%20' + formatRupiah(total) + '%20untuk%20' + activeCategory + '%20(No%20Reg%3A%20{{ $prospek->no_registrasi ?? '-' }}%2C%20Order%20ID%3A%20' + (orderId || '-') + ').%20Berikut%20bukti%20transfernya%3A'"
                   target="_blank"
                   @click="setTimeout(() => window.location.reload(), 1200)"
                   class="flex-1 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-xs font-bold text-white text-center shadow-xs cursor-pointer">
                    Konfirmasi WhatsApp
                </a>
            </div>
        </div>
    </div>

    <!-- Modal Detail Tagihan Belum Dibayar (Fitur Seperti Shopee 'Belum Dibayar') -->
    <div x-show="detailPendingModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-2xl space-y-4" @click.away="detailPendingModalOpen = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-10 h-10 rounded-2xl bg-amber-50 text-amber-600 flex items-center justify-center">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900 font-display">Tagihan Belum Dibayar</h3>
                        <p class="text-xs text-slate-500">Rincian tagihan & nomor rekening resmi UCIC</p>
                    </div>
                </div>
                <button type="button" @click="detailPendingModalOpen = false" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Info Order & Status -->
            <div class="bg-slate-50 rounded-2xl p-4 border border-slate-200/80 space-y-2 text-xs">
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Order ID:</span>
                    <span class="font-mono font-bold text-slate-900" x-text="selectedPending.orderId || '-'"></span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Kategori / Rincian:</span>
                    <span class="font-semibold text-slate-800" x-text="selectedPending.detail || selectedPending.kategori || '-'"></span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Waktu Dibuat:</span>
                    <span class="text-slate-700" x-text="selectedPending.tanggal || '-'"></span>
                </div>
                <div class="pt-2 border-t border-slate-200/80 flex items-center justify-between text-sm">
                    <span class="font-bold text-slate-800">Total Pembayaran:</span>
                    <span class="font-extrabold text-[#0b3d82] font-display text-base" x-text="selectedPending.nominalFormatted || '-'"></span>
                </div>
            </div>

            <!-- Action Buka Form Pembayaran Online (Jika ada token) -->
            <template x-if="selectedPending.snapToken">
                <div class="p-3.5 bg-blue-50/70 rounded-2xl border border-blue-200 flex items-center justify-between gap-3">
                    <div class="text-xs">
                        <span class="font-bold text-slate-900 block">Pembayaran Online Otomatis</span>
                        <span class="text-[11px] text-slate-500">Buka kembali popup pembayaran resmi UCIC</span>
                    </div>
                    <button type="button"
                            @click="openSnapPay(selectedPending.snapToken, selectedPending.orderId); detailPendingModalOpen = false;"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-[#0b3d82] hover:bg-[#082a5c] transition cursor-pointer flex items-center gap-1.5 shadow-xs shrink-0">
                        <svg class="w-3.5 h-3.5 text-amber-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                        </svg>
                        <span>Buka Form Bayar</span>
                    </button>
                </div>
            </template>

            <!-- Daftar Rekening Bank Kampus UCIC (Dinamis dari Admin) -->
            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-800">Daftar Rekening Resmi Kampus UCIC:</span>
                    <span class="text-[10px] text-slate-400">Salin rekening jika transfer manual</span>
                </div>
                <div class="space-y-2 max-h-52 overflow-y-auto pr-1">
                    @forelse($bankAccounts as $bank)
                        <div class="p-3 bg-white rounded-xl border border-slate-200 shadow-2xs space-y-1.5 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-slate-900">{{ $bank->bank_name }}</span>
                                <span class="text-[11px] text-slate-500">A/N: <strong class="text-slate-800">{{ $bank->account_name }}</strong></span>
                            </div>
                            <div class="flex items-center justify-between bg-slate-50 px-2.5 py-1.5 rounded-lg border border-slate-100">
                                <span class="font-mono font-bold text-sm text-[#0b3d82] select-all">{{ $bank->account_number }}</span>
                                <button type="button"
                                        @click="copyText('{{ $bank->account_number }}', 'pending_{{ $bank->id }}')"
                                        class="px-2 py-0.5 rounded text-[11px] font-bold transition flex items-center gap-1 cursor-pointer"
                                        :class="copiedId === 'pending_{{ $bank->id }}' ? 'bg-emerald-600 text-white' : 'bg-white hover:bg-slate-100 text-slate-700 border border-slate-200'">
                                    <template x-if="copiedId === 'pending_{{ $bank->id }}'">
                                        <span class="flex items-center gap-1">
                                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            Tersalin!
                                        </span>
                                    </template>
                                    <template x-if="copiedId !== 'pending_{{ $bank->id }}'">
                                        <span class="flex items-center gap-1">
                                            <svg class="w-3 h-3 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                            Salin
                                        </span>
                                    </template>
                                </button>
                            </div>
                            @if($bank->notes)
                                <p class="text-[10px] text-slate-400">{{ $bank->notes }}</p>
                            @endif
                        </div>
                    @empty
                        <div class="p-3 bg-slate-50 rounded-xl text-center text-xs text-slate-500">
                            Tidak ada rekening aktif yang terdaftar.
                        </div>
                    @endforelse
                </div>
            </div>

            <div class="pt-2 flex items-center gap-2">
                <button type="button"
                        @click="detailPendingModalOpen = false"
                        class="w-full py-2.5 rounded-xl border border-slate-300 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
    // Fallback kalkulasi total pendaftaran instan (hanya aktif jika Alpine tidak aktif)
    (function() {
        function calculateAndSync() {
            // Jika Alpine aktif, biarkan sistem reaktif Alpine yang mengelola display & button text
            if (window.Alpine || (document.getElementById('pmb-pembayaran-container') && document.getElementById('pmb-pembayaran-container')._x_dataStack)) {
                return;
            }

            var checkboxes = document.querySelectorAll('.fee-checkbox');
            var totalDisplay = document.getElementById('total-pembayaran-display');
            var btnText = document.getElementById('btn-lanjut-bayar-text');
            var btnBayar = document.getElementById('btn-lanjut-bayar');

            var sum = 0;
            checkboxes.forEach(function(cb) {
                if (cb.checked && !cb.disabled) {
                    var price = parseInt(cb.getAttribute('data-price') || '0', 10);
                    sum += price;
                }
            });

            var formatted = 'Rp ' + sum.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            if (totalDisplay) {
                totalDisplay.textContent = formatted;
            }
            if (btnText && !btnText.textContent.includes('Menghubungkan')) {
                btnText.textContent = sum === 0 ? 'Pilih minimal 1 komponen biaya' : ('Lanjutkan Pembayaran - ' + formatted);
            }
            if (btnBayar) {
                if (sum === 0) {
                    btnBayar.disabled = true;
                    btnBayar.classList.add('bg-slate-300', 'text-slate-500', 'cursor-not-allowed');
                    btnBayar.classList.remove('bg-[#0b3d82]', 'hover:bg-[#082a5c]', 'text-white');
                } else {
                    btnBayar.disabled = false;
                    btnBayar.classList.remove('bg-slate-300', 'text-slate-500', 'cursor-not-allowed');
                    btnBayar.classList.add('bg-[#0b3d82]', 'hover:bg-[#082a5c]', 'text-white');
                }
            }
        }

        window.syncFeeFallback = calculateAndSync;

        document.addEventListener('DOMContentLoaded', function() {
            if (window.Alpine || (document.getElementById('pmb-pembayaran-container') && document.getElementById('pmb-pembayaran-container')._x_dataStack)) {
                return;
            }
            var checkboxes = document.querySelectorAll('.fee-checkbox');
            checkboxes.forEach(function(cb) {
                cb.addEventListener('change', calculateAndSync);
            });
            var uktSelect = document.getElementById('select-ukt-period');
            if (uktSelect) {
                uktSelect.addEventListener('change', calculateAndSync);
            }
        });
    })();
</script>
@endpush
