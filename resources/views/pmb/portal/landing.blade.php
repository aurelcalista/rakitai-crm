<!doctype html>
<html lang="id" class="scroll-smooth">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>PMB 2027/2028 — Universitas Catur Insan Cendekia</title>
    <meta
      name="description"
      content="Penerimaan Mahasiswa Baru UCIC Cirebon 2027/2028. Kuliah relevan di era teknologi AI dengan fasilitas modern, pilihan kelas reguler dan kelas karyawan."
    />
    <link rel="icon" type="image/png" href="{{ asset('images/logo-no-text.png') }}" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
      rel="stylesheet"
    />
    <script>
      window.PMB_CONFIG = {
        registerUrl: "{{ route('pmb.register') }}",
        portalUrl: "{{ route('pmb.portal') }}",
        assetBase: "{{ rtrim(asset('pmb-landing'), '/') }}"
      };
    </script>
    <link rel="stylesheet" crossorigin href="{{ asset('pmb-landing/assets/index-CMU7mO8V.css') }}" />
  </head>
  <body class="font-sans text-slate-100 bg-[#060B18] antialiased selection:bg-ucic-yellow/30 selection:text-ucic-yellow overflow-x-hidden">
    <div id="root"></div>
    <script type="module" crossorigin src="{{ asset('pmb-landing/assets/index-DD4HjzZK.js') }}"></script>
  </body>
</html>
