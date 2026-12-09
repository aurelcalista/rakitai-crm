<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tambah Kontak Cepat - CRM UCIC</title>
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('images/logo-ucic.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/logo-ucic.png') }}">
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .font-sans { font-family: 'Plus Jakarta Sans', sans-serif; }
        .font-inter { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="font-sans antialiased text-slate-800 bg-[#F5F8FF] selection:bg-blue-600 selection:text-white" x-data="{ isLoading: false }">
    <!-- Ambient Backgrounds -->
    <div class="fixed -top-40 -left-40 w-96 h-96 bg-blue-300/30 rounded-full blur-3xl pointer-events-none -z-10"></div>
    <div class="fixed top-1/4 right-0 w-80 h-80 bg-emerald-300/20 rounded-full blur-3xl pointer-events-none -z-10"></div>

    <div class="min-h-screen flex flex-col justify-center py-10 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-md mx-auto">
            <div class="flex justify-center items-center gap-3 mb-6 mt-4">
                <img src="{{ asset('images/logo-ucic.png') }}" alt="Logo UCIC" class="h-28 w-auto object-contain">
            </div>
            
            
        </div>

        <div class="w-full max-w-xl mx-auto">
            <div class="bg-white py-8 px-5 shadow-2xl shadow-blue-500/10 rounded-3xl sm:rounded-[2rem] sm:px-10 border border-slate-100">
                <form action="{{ route('kontak-cepat.store') }}" method="POST"
                      x-data="{
                          prospectType: 'Sekolah',
                          manualSchool: {{ old('sekolah_manual') ? 'true' : 'false' }},
                          manualSchoolName: '{{ addslashes(old('sekolah_manual', '')) }}',
                          sekolahsList: {{ json_encode($sekolahs->map(fn($s) => [
                              'id' => $s->id,
                              'nama' => $s->nama,
                              'wilayah' => $s->wilayah ? $s->wilayah->nama : ''
                          ])) }},
                          async handleSubmit(e) {
                              if (this.manualSchool && this.manualSchoolName.trim()) {
                                  const result = await window.checkSchoolDuplicate({
                                      manualName: this.manualSchoolName,
                                      schoolList: this.sekolahsList,
                                      onUseExisting: (matched) => {
                                          this.manualSchool = false;
                                          this.manualSchoolName = '';
                                          window.dispatchEvent(new CustomEvent('select-item', {
                                              detail: { name: 'sekolah_id', value: String(matched.id), label: matched.nama }
                                          }));
                                      }
                                  });
                                  if (result === false) {
                                      this.isLoading = false;
                                      return;
                                  }
                              }
                              this.isLoading = true;
                              e.target.submit();
                          }
                      }"
                      @submit.prevent="handleSubmit($event)"
                      x-on:switch-manual.window="if ($event.detail.name === 'sekolah_id') { manualSchool = true; manualSchoolName = $event.detail.search; }"
                      class="space-y-6">
                    @csrf
                    
                    @if ($errors->any())
                        <div class="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-sm font-medium">
                            <ul class="list-disc list-inside">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if(!empty($qrInvalid))
                        <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-xs font-medium">
                            Kode QR Event tidak dikenali. Anda tetap dapat mengisi form presensi reguler di bawah ini.
                        </div>
                    @endif

                    @if(!empty($event))
                        <div class="bg-indigo-50 border border-indigo-200 rounded-2xl p-4 flex items-start gap-3">
                            <div class="w-9 h-9 rounded-xl bg-indigo-600 text-white flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" /></svg>
                            </div>
                            <div class="text-xs">
                                <div class="font-extrabold text-indigo-900 uppercase tracking-wider text-[10px]">Absensi QR Kegiatan PMB</div>
                                <div class="font-bold text-slate-900 text-sm mt-0.5">{{ $event->name ?: $event->nama }}</div>
                                <div class="text-slate-600 mt-0.5">
                                    {{ $event->tanggal ? \Carbon\Carbon::parse($event->tanggal)->translatedFormat('d M Y') : '' }}
                                    {{ $event->lokasi ? ' • ' . $event->lokasi : '' }}
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="event_qr" value="{{ $event->qr_code }}">
                    @elseif(!empty($eventQr) && empty($qrInvalid))
                        <input type="hidden" name="event_qr" value="{{ $eventQr }}">
                    @endif

                    <input type="hidden" name="jenis_instansi" value="Sekolah">

                    <!-- Nama Lengkap -->
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-1">Nama Lengkap <span class="text-rose-500">*</span></label>
                        <input type="text" name="nama" value="{{ old('nama') }}" required class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition">
                    </div>

                    <!-- Sekolah Selector -->
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label class="block text-sm font-bold text-slate-700">Nama Sekolah <span class="text-rose-500">*</span></label>
                            <button type="button"
                                    @click="manualSchool = !manualSchool"
                                    class="text-xs text-blue-600 hover:text-blue-800 font-semibold cursor-pointer">
                                <span x-show="!manualSchool">+ Sekolah belum terdaftar? Ketik Manual</span>
                                <span x-show="manualSchool">&larr; Pilih dari Master Sekolah</span>
                            </button>
                        </div>

                        <div x-show="!manualSchool">
                            <x-searchable-select
                                name="sekolah_id"
                                :options="$sekolahs"
                                placeholder="-- Ketik untuk mencari Sekolah... --"
                                :value="old('sekolah_id')"
                            />
                        </div>

                        <div x-show="manualSchool" style="display: none;">
                            <input type="text"
                                   name="sekolah_manual"
                                   x-model="manualSchoolName"
                                   placeholder="Contoh: SMK NEGERI 1 CIREBON"
                                   class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition">
                            <p class="text-[11px] text-slate-400 mt-1">Jika sekolah Anda belum terdaftar di database, ketik nama sekolah secara lengkap.</p>
                        </div>
                    </div>

                    <!-- Kelas / Tingkat -->
                    <div x-show="prospectType === 'Sekolah'">
                        <label class="block text-sm font-bold text-slate-700 mb-1">Kelas <span class="text-rose-500">*</span></label>
                        <input type="text" name="asal_kelas" value="{{ old('asal_kelas') }}" class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition" placeholder="Contoh: 12 RPL 1 / 12 MIPA 1">
                    </div>



                    <!-- No WhatsApp -->
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-1">Nomor WhatsApp <span class="text-rose-500">*</span></label>
                        <x-input-whatsapp name="no_whatsapp" value="{{ old('no_whatsapp') }}" required placeholder="8123456789" />
                    </div>

                    <!-- No WhatsApp Orang Tua -->
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-1">Nomor WhatsApp Orang Tua/Wali <span class="text-sm font-normal text-slate-500">(Opsional)</span></label>
                        <x-input-whatsapp name="wa_ortu" value="{{ old('wa_ortu') }}" placeholder="8123456789" />
                    </div>

                    <!-- Prodi -->
                    <div x-data="{ selectedProdi: '{{ old('prodi_id') }}' }">
                        <label class="block text-sm font-bold text-slate-700 mb-1">Pilihan Program Studi <span class="text-rose-500">*</span></label>
                        <select name="prodi_id" x-model="selectedProdi" required class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition appearance-none mb-3">
                            <option value="">-- Pilih Program Studi --</option>
                            @foreach($prodis as $prodi)
                                <option value="{{ $prodi->id }}" {{ old('prodi_id') == $prodi->id ? 'selected' : '' }}>
                                    {{ $prodi->jenjang }} {{ $prodi->nama }}
                                </option>
                            @endforeach
                            <option value="lainnya" {{ old('prodi_id') == 'lainnya' ? 'selected' : '' }}>Lainnya</option>
                        </select>

                        <!-- Input Text Prodi Lainnya -->
                        <div x-show="selectedProdi === 'lainnya'" x-transition style="display: none;">
                            <label class="block text-sm font-bold text-slate-700 mb-1">Sebutkan Program Studi <span class="text-rose-500">*</span></label>
                            <input type="text" name="prodi_lainnya" value="{{ old('prodi_lainnya') }}" :required="selectedProdi === 'lainnya'" class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 text-slate-800 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition" placeholder="Ketik program studi pilihan Anda">
                        </div>
                    </div>

                    <!-- Kelas -->
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-2">Pilihan Kelas <span class="text-rose-500">*</span></label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label class="flex items-center justify-center p-3 rounded-xl border cursor-pointer text-sm font-bold text-center transition bg-slate-50 border-slate-200 text-slate-600 hover:bg-white hover:border-slate-300">
                                <input type="radio" name="kelas" value="Reguler" required class="mr-2 text-blue-600" {{ old('kelas') == 'Reguler' ? 'checked' : '' }}>
                                <span>Reguler (Pagi)</span>
                            </label>
                            <label class="flex items-center justify-center p-3 rounded-xl border cursor-pointer text-sm font-bold text-center transition bg-slate-50 border-slate-200 text-slate-600 hover:bg-white hover:border-slate-300">
                                <input type="radio" name="kelas" value="Karyawan" required class="mr-2 text-blue-600" {{ old('kelas') == 'Karyawan' ? 'checked' : '' }}>
                                <span>Karyawan (Sore)</span>
                            </label>
                        </div>
                    </div>

                    <div class="pt-4 mt-6 border-t border-slate-100">
                        <button type="submit" :disabled="isLoading" class="w-full flex justify-center items-center gap-2 py-4 px-4 border border-transparent rounded-xl shadow-lg shadow-blue-500/30 text-lg font-black text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-all disabled:opacity-70 disabled:cursor-not-allowed">
                            <span x-show="!isLoading">Kirim Data Saya</span>
                            <span x-show="isLoading">Memproses...</span>
                            <svg x-show="isLoading" x-cloak class="animate-spin -ml-1 mr-3 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </button>
                    </div>
                </form>
            </div>
            
            <div class="text-center mt-8">
                <a href="{{ url('/') }}" class="text-sm font-semibold text-slate-500 hover:text-blue-600 transition-colors flex justify-center items-center gap-1">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    Kembali ke Beranda
                </a>
            </div>
        </div>
    </div>
</body>
</html>
