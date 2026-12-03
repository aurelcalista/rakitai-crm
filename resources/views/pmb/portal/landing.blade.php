<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>PMB UCIC 2027/2028 – Kampus Teknologi AI Cirebon</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="https://pmb.cic.ac.id/assets/img/favicon.png" />
    <link rel="apple-touch-icon" href="https://pmb.cic.ac.id/assets/img/apple-touch-icon.png" />

    <!-- SEO Meta -->
    <meta name="description"
        content="Daftar kuliah di Universitas Catur Insan Cendekia (UCIC) Cirebon. Kampus teknologi AI pertama di Cirebon. Beasiswa hingga 60%, bootcamp AI bersertifikat industri." />
    <meta name="keywords"
        content="PMB UCIC, kuliah Cirebon, kampus AI Cirebon, Universitas Catur Insan Cendekia, beasiswa kuliah" />
    <meta name="author" content="UCIC" />

    <!-- Open Graph -->
    <meta property="og:type" content="website" />
    <meta property="og:url" content="https://pmb.cic.ac.id" />
    <meta property="og:title"
        content="PMB UCIC 2027/2028 – Kampus Teknologi AI Cirebon" />
    <meta property="og:description"
        content="Daftar kuliah di UCIC Cirebon. Beasiswa 60%, bootcamp AI bersertifikat, kelas IoT & Robotik terintegrasi." />
    <meta property="og:image" content="https://pmb.cic.ac.id/assets/img/pmb_ucic_promo.jpeg" />

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title"
        content="PMB UCIC 2027/2028 – Kampus Teknologi AI Cirebon" />
    <meta name="twitter:description"
        content="Daftar kuliah di UCIC Cirebon. Beasiswa 60%, bootcamp AI bersertifikat." />
    <meta name="twitter:image" content="https://pmb.cic.ac.id/assets/img/pmb_ucic_promo.jpeg" />
    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=Space+Grotesk:wght@400;500;700&display=swap"
        rel="stylesheet" />
    <style>
        *,
        *::before,
        *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --blue: #1A5FAB;
            --blue-dk: #0D3B6E;
            --blue-lt: #3276C3;
            --gold: #F5A623;
            --gold-dk: #D4881B;
            --white: #FFFFFF;
            --off: #F4F7FC;
            --text: #1A2B45;
            --muted: #64748B;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: var(--text);
            background: var(--white);
            overflow-x: hidden;
        }

        /* ── NAV ── */
        nav {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 999;
            background: rgba(13, 59, 110, .92);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            padding: 14px 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid rgba(245, 166, 35, .25);
        }

        .nav-logo {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .nav-logo img {
            height: 40px;
            width: auto;
            object-fit: contain;
        }

        .nav-logo-badge {
            width: 42px;
            height: 42px;
            background: var(--gold);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 900;
            font-size: 13px;
            color: var(--blue-dk);
            letter-spacing: -.5px;
        }

        .nav-logo-text {
            color: var(--white);
            font-weight: 700;
            font-size: 14px;
            line-height: 1.2;
        }

        .nav-logo-text span {
            color: var(--gold);
            display: block;
            font-size: 11px;
            font-weight: 500;
        }

        .nav-cta {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .btn-nav-wa {
            background: #25D366;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 9px 18px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: transform .15s, box-shadow .15s;
        }

        .btn-nav-wa:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 14px rgba(37, 211, 102, .4);
        }

        .btn-nav-daftar {
            background: var(--gold);
            color: var(--blue-dk);
            border: none;
            border-radius: 8px;
            padding: 9px 18px;
            font-size: 13px;
            font-weight: 800;
            cursor: pointer;
            text-decoration: none;
            transition: transform .15s, box-shadow .15s;
        }

        .btn-nav-daftar:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 14px rgba(245, 166, 35, .5);
        }

        /* ── HERO ── */
        .hero {
            min-height: 100vh;
            background: linear-gradient(135deg, #0D3B6E 0%, #1A5FAB 55%, #1A5FAB 100%);
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            padding: 110px 5% 60px;
        }

        .hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                radial-gradient(ellipse 60% 50% at 70% 50%, rgba(245, 166, 35, .12) 0%, transparent 70%),
                radial-gradient(ellipse 40% 80% at 10% 80%, rgba(255, 255, 255, .04) 0%, transparent 60%);
            pointer-events: none;
        }

        /* decorative circles */
        .hero::after {
            content: '';
            position: absolute;
            width: 600px;
            height: 600px;
            border-radius: 50%;
            border: 1px solid rgba(245, 166, 35, .12);
            right: -80px;
            bottom: -120px;
            pointer-events: none;
        }

        .hero-inner {
            max-width: 1200px;
            margin: 0 auto;
            width: 100%;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 48px;
            align-items: center;
            position: relative;
            z-index: 1;
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(245, 166, 35, .18);
            border: 1px solid rgba(245, 166, 35, .4);
            border-radius: 100px;
            padding: 6px 14px;
            margin-bottom: 20px;
            color: var(--gold);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .5px;
        }

        .hero-badge span {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--gold);
            animation: pulse 1.5s infinite;
        }

        @keyframes pulse {

            0%,
            100% {
                opacity: 1;
                transform: scale(1)
            }

            50% {
                opacity: .5;
                transform: scale(.8)
            }
        }

        .hero h1 {
            font-size: clamp(28px, 4.5vw, 54px);
            font-weight: 900;
            color: var(--white);
            line-height: 1.12;
            margin-bottom: 20px;
            letter-spacing: -.5px;
        }

        .hero h1 em {
            color: var(--gold);
            font-style: normal;
        }

        .hero-sub {
            color: rgba(255, 255, 255, .78);
            font-size: clamp(14px, 1.6vw, 17px);
            line-height: 1.65;
            margin-bottom: 32px;
            max-width: 480px;
        }

        /* countdown */
        .countdown-wrap {
            margin-bottom: 32px;
        }

        .countdown-label {
            color: var(--gold);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 12px;
        }

        .countdown {
            display: flex;
            gap: 12px;
        }

        .cd-box {
            background: rgba(255, 255, 255, .1);
            border: 1px solid rgba(245, 166, 35, .3);
            border-radius: 10px;
            padding: 12px 16px;
            text-align: center;
            min-width: 68px;
        }

        .cd-num {
            font-size: 28px;
            font-weight: 900;
            color: var(--white);
            line-height: 1;
        }

        .cd-unit {
            font-size: 10px;
            color: rgba(255, 255, 255, .55);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .5px;
            margin-top: 4px;
        }

        .pmb-closed-notice {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: rgba(255, 255, 255, .08);
            border: 1px solid rgba(255, 255, 255, .2);
            border-radius: 12px;
            padding: 14px 20px;
            margin-bottom: 32px;
            color: rgba(255, 255, 255, .8);
            font-size: 14px;
            font-weight: 600;
            line-height: 1.4;
        }

        .pmb-closed-notice strong {
            color: #fff;
            display: block;
            font-size: 15px;
        }

        .hero-badge--closed {
            background: rgba(255, 255, 255, .1);
            border-color: rgba(255, 255, 255, .25);
            color: rgba(255, 255, 255, .7);
        }

        .hero-badge--closed span {
            background: rgba(255, 255, 255, .4);
            animation: none;
        }

        .hero-ctas {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .btn-primary {
            background: var(--gold);
            color: var(--blue-dk);
            border: none;
            border-radius: 12px;
            padding: 15px 28px;
            font-size: 15px;
            font-weight: 800;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform .2s, box-shadow .2s;
            box-shadow: 0 6px 20px rgba(245, 166, 35, .45);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 28px rgba(245, 166, 35, .55);
        }

        .btn-wa {
            background: #25D366;
            color: #fff;
            border: none;
            border-radius: 12px;
            padding: 15px 28px;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform .2s, box-shadow .2s;
        }

        .btn-wa:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(37, 211, 102, .45);
        }

        /* hero right – promo card */
        .hero-card {
            background: rgba(255, 255, 255, .07);
            border: 1px solid rgba(255, 255, 255, .15);
            border-radius: 24px;
            padding: 32px;
            backdrop-filter: blur(10px);
            position: relative;
        }

        .hero-card::before {
            content: 'PROMO';
            position: absolute;
            top: -14px;
            left: 28px;
            background: var(--gold);
            color: var(--blue-dk);
            font-size: 11px;
            font-weight: 900;
            letter-spacing: 1.5px;
            padding: 4px 14px;
            border-radius: 100px;
        }

        .discount-big {
            text-align: center;
            margin-bottom: 24px;
        }

        .discount-big .pct {
            font-size: 88px;
            font-weight: 900;
            color: var(--gold);
            line-height: 1;
        }

        .discount-big .label {
            color: rgba(255, 255, 255, .8);
            font-size: 16px;
            font-weight: 600;
        }

        .discount-big .sublabel {
            color: var(--gold);
            font-size: 13px;
            font-weight: 700;
        }

        .card-perks {
            list-style: none;
            margin-bottom: 28px;
        }

        .card-perks li {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            color: rgba(255, 255, 255, .85);
            font-size: 13.5px;
            line-height: 1.5;
            padding: 7px 0;
            border-bottom: 1px solid rgba(255, 255, 255, .07);
        }

        .card-perks li:last-child {
            border: none;
        }

        .card-perks li::before {
            content: '✓';
            color: var(--gold);
            font-weight: 900;
            font-size: 14px;
            flex-shrink: 0;
            margin-top: 1px;
        }

        .card-quota {
            background: rgba(245, 166, 35, .15);
            border: 1px solid rgba(245, 166, 35, .3);
            border-radius: 10px;
            padding: 10px 16px;
            text-align: center;
            color: var(--gold);
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 16px;
        }

        .btn-full {
            width: 100%;
            background: var(--gold);
            color: var(--blue-dk);
            border: none;
            border-radius: 12px;
            padding: 15px;
            font-size: 15px;
            font-weight: 800;
            cursor: pointer;
            text-decoration: none;
            display: block;
            text-align: center;
            transition: transform .2s, box-shadow .2s;
        }

        .btn-full:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(245, 166, 35, .55);
        }

        /* ── STATS STRIP ── */
        .stats {
            background: var(--blue-dk);
            padding: 28px 5%;
        }

        .stats-inner {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-around;
            gap: 20px;
        }

        .stat {
            text-align: center;
            color: var(--white);
        }

        .stat-num {
            font-size: 36px;
            font-weight: 900;
            color: var(--gold);
            line-height: 1;
        }

        .stat-label {
            font-size: 12px;
            color: rgba(255, 255, 255, .65);
            font-weight: 500;
            margin-top: 4px;
        }

        /* ── SECTION COMMON ── */
        section {
            padding: 80px 5%;
        }

        .section-tag {
            display: inline-block;
            background: rgba(26, 95, 171, .1);
            color: var(--blue);
            border-radius: 100px;
            padding: 5px 16px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .5px;
            text-transform: uppercase;
            margin-bottom: 12px;
        }

        h2.section-title {
            font-size: clamp(24px, 3.5vw, 40px);
            font-weight: 900;
            color: var(--text);
            line-height: 1.2;
            margin-bottom: 16px;
            letter-spacing: -.5px;
        }

        h2.section-title em {
            color: var(--blue);
            font-style: normal;
        }

        .section-sub {
            color: var(--muted);
            font-size: 16px;
            line-height: 1.65;
            max-width: 580px;
        }

        /* ── USP ── */
        .usp {
            background: var(--off);
        }

        .usp-inner {
            max-width: 1200px;
            margin: 0 auto;
        }

        .usp-header {
            text-align: center;
            margin-bottom: 52px;
        }

        .usp-header .section-sub {
            margin: 0 auto;
        }

        .usp-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 24px;
        }

        .usp-card {
            background: var(--white);
            border: 1px solid rgba(0, 0, 0, .07);
            border-radius: 20px;
            padding: 32px 28px;
            transition: transform .25s, box-shadow .25s;
            position: relative;
            overflow: hidden;
        }

        .usp-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 16px 40px rgba(26, 95, 171, .1);
        }

        .usp-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--blue), var(--gold));
        }

        .usp-icon {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            background: linear-gradient(135deg, var(--blue), var(--blue-lt));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            margin-bottom: 20px;
        }

        .usp-card h3 {
            font-size: 16px;
            font-weight: 800;
            color: var(--text);
            margin-bottom: 10px;
        }

        .usp-card p {
            font-size: 14px;
            color: var(--muted);
            line-height: 1.65;
        }

        /* ── PRODI ── */
        .prodi-inner {
            max-width: 1200px;
            margin: 0 auto;
        }

        .prodi-header {
            margin-bottom: 40px;
        }

        .prodi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
        }

        .prodi-card {
            background: var(--white);
            border: 1.5px solid rgba(26, 95, 171, .12);
            border-radius: 18px;
            padding: 28px 24px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            transition: border-color .2s, box-shadow .2s, transform .2s;
        }

        .prodi-card:hover {
            border-color: var(--blue);
            box-shadow: 0 8px 24px rgba(26, 95, 171, .12);
            transform: translateY(-3px);
        }

        .prodi-badge {
            display: inline-block;
            background: rgba(26, 95, 171, .08);
            color: var(--blue);
            border-radius: 6px;
            padding: 3px 10px;
            font-size: 11px;
            font-weight: 700;
        }

        .prodi-card h3 {
            font-size: 15px;
            font-weight: 800;
            color: var(--text);
            line-height: 1.3;
        }

        .prodi-card p {
            font-size: 13px;
            color: var(--muted);
            line-height: 1.6;
            flex: 1;
        }

        .prodi-link {
            color: var(--blue);
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .prodi-link:hover {
            text-decoration: underline;
        }

        /* ── ALUR PMB ── */
        .alur {
            background: var(--blue-dk);
        }

        .alur-inner {
            max-width: 1100px;
            margin: 0 auto;
        }

        .alur .section-tag {
            background: rgba(245, 166, 35, .2);
            color: var(--gold);
        }

        .alur h2.section-title {
            color: var(--white);
        }

        .alur h2.section-title em {
            color: var(--gold);
        }

        .alur .section-sub {
            color: rgba(255, 255, 255, .65);
        }

        .steps {
            display: flex;
            flex-wrap: wrap;
            gap: 0;
            position: relative;
            margin-top: 48px;
        }

        .step {
            flex: 1 1 140px;
            text-align: center;
            padding: 0 16px;
            position: relative;
        }

        .step:not(:last-child)::after {
            content: '→';
            position: absolute;
            right: -10px;
            top: 28px;
            color: rgba(245, 166, 35, .5);
            font-size: 20px;
        }

        .step-num {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--gold), var(--gold-dk));
            color: var(--blue-dk);
            font-size: 22px;
            font-weight: 900;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
        }

        .step h4 {
            font-size: 13px;
            font-weight: 700;
            color: var(--white);
            margin-bottom: 6px;
        }

        .step p {
            font-size: 12px;
            color: rgba(255, 255, 255, .55);
            line-height: 1.5;
        }

        /* ── CTA BANNER ── */
        .cta-banner {
            background: linear-gradient(135deg, var(--blue) 0%, var(--blue-dk) 100%);
            position: relative;
            overflow: hidden;
        }

        .cta-banner::before {
            content: '';
            position: absolute;
            width: 500px;
            height: 500px;
            border-radius: 50%;
            border: 1px solid rgba(245, 166, 35, .15);
            right: -100px;
            top: -150px;
            pointer-events: none;
        }

        .cta-inner {
            max-width: 900px;
            margin: 0 auto;
            text-align: center;
            position: relative;
            z-index: 1;
        }

        .cta-inner h2 {
            font-size: clamp(24px, 4vw, 44px);
            font-weight: 900;
            color: var(--white);
            margin-bottom: 16px;
            letter-spacing: -.5px;
        }

        .cta-inner h2 em {
            color: var(--gold);
            font-style: normal;
        }

        .cta-inner p {
            color: rgba(255, 255, 255, .75);
            font-size: 16px;
            margin-bottom: 36px;
            line-height: 1.65;
        }

        .cta-buttons {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 14px;
        }

        .btn-wa-big {
            background: #25D366;
            color: #fff;
            border: none;
            border-radius: 14px;
            padding: 18px 36px;
            font-size: 16px;
            font-weight: 800;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 8px 28px rgba(37, 211, 102, .4);
            transition: transform .2s, box-shadow .2s;
        }

        .btn-wa-big:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 36px rgba(37, 211, 102, .55);
        }

        .btn-outline {
            background: transparent;
            color: var(--white);
            border: 2px solid rgba(255, 255, 255, .4);
            border-radius: 14px;
            padding: 18px 36px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: border-color .2s, background .2s;
        }

        .btn-outline:hover {
            border-color: var(--gold);
            background: rgba(245, 166, 35, .08);
        }

        /* ── TESTIMONIAL ── */
        .testi {
            background: var(--off);
        }

        .testi-inner {
            max-width: 1200px;
            margin: 0 auto;
        }

        .testi-header {
            text-align: center;
            margin-bottom: 48px;
        }

        .testi-header .section-sub {
            margin: 0 auto;
        }

        .testi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 24px;
        }

        .testi-card {
            background: var(--white);
            border-radius: 20px;
            padding: 28px;
            border: 1px solid rgba(0, 0, 0, .06);
            transition: transform .2s, box-shadow .2s;
        }

        .testi-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 32px rgba(0, 0, 0, .08);
        }

        .testi-stars {
            color: var(--gold);
            font-size: 16px;
            margin-bottom: 14px;
        }

        .testi-text {
            font-size: 14px;
            color: var(--muted);
            line-height: 1.7;
            margin-bottom: 18px;
            font-style: italic;
        }

        .testi-author {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .testi-avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            font-weight: 800;
            color: var(--white);
            flex-shrink: 0;
        }

        .testi-name {
            font-size: 14px;
            font-weight: 700;
            color: var(--text);
        }

        .testi-prodi {
            font-size: 12px;
            color: var(--muted);
        }

        /* ── CONTACT ── */
        .contact-inner {
            max-width: 1000px;
            margin: 0 auto;
        }

        .contact-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 32px;
            align-items: start;
        }

        .contact-info h2 {
            font-size: clamp(22px, 3vw, 36px);
            font-weight: 900;
            color: var(--text);
            margin-bottom: 20px;
            letter-spacing: -.5px;
        }

        .contact-info h2 em {
            color: var(--blue);
            font-style: normal;
        }

        .contact-item {
            display: flex;
            gap: 14px;
            align-items: flex-start;
            margin-bottom: 20px;
        }

        .contact-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: rgba(26, 95, 171, .1);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            flex-shrink: 0;
        }

        .contact-item-text p {
            font-size: 13px;
            color: var(--muted);
        }

        .contact-item-text strong {
            font-size: 15px;
            color: var(--text);
        }

        .wa-card {
            background: linear-gradient(135deg, #25D366, #1DA851);
            border-radius: 20px;
            padding: 36px;
            text-align: center;
            color: #fff;
        }

        .wa-icon {
            font-size: 52px;
            margin-bottom: 16px;
        }

        .wa-card h3 {
            font-size: 20px;
            font-weight: 800;
            margin-bottom: 10px;
        }

        .wa-card p {
            font-size: 14px;
            opacity: .85;
            margin-bottom: 24px;
            line-height: 1.6;
        }

        .btn-wa-card {
            background: #fff;
            color: #1DA851;
            border: none;
            border-radius: 12px;
            padding: 14px 28px;
            font-size: 15px;
            font-weight: 800;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform .2s;
        }

        .btn-wa-card:hover {
            transform: scale(1.03);
        }

        /* ── FOOTER ── */
        footer {
            background: var(--blue-dk);
            padding: 40px 5% 24px;
            color: rgba(255, 255, 255, .7);
        }

        .footer-inner {
            max-width: 1200px;
            margin: 0 auto;
        }

        .footer-top {
            display: flex;
            flex-wrap: wrap;
            gap: 32px;
            justify-content: space-between;
            margin-bottom: 32px;
            padding-bottom: 32px;
            border-bottom: 1px solid rgba(255, 255, 255, .1);
        }

        .footer-brand .nav-logo {
            margin-bottom: 12px;
        }

        .footer-brand p {
            font-size: 13px;
            line-height: 1.65;
            max-width: 260px;
        }

        .footer-col h4 {
            color: var(--white);
            font-size: 14px;
            font-weight: 700;
            margin-bottom: 14px;
        }

        .footer-col a {
            display: block;
            color: rgba(255, 255, 255, .6);
            font-size: 13px;
            text-decoration: none;
            margin-bottom: 8px;
            transition: color .15s;
        }

        .footer-col a:hover {
            color: var(--gold);
        }

        .footer-bottom {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            font-size: 12px;
        }

        .footer-bottom a {
            color: rgba(255, 255, 255, .5);
            text-decoration: none;
        }

        .footer-bottom a:hover {
            color: var(--gold);
        }

        /* ── FLOATING WA ── */
        .float-wa {
            position: fixed;
            bottom: 28px;
            right: 24px;
            z-index: 900;
            background: #25D366;
            color: #fff;
            width: 58px;
            height: 58px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            text-decoration: none;
            box-shadow: 0 6px 24px rgba(37, 211, 102, .55);
            animation: bounce-in .6s .5s both;
            transition: transform .2s;
        }

        .float-wa:hover {
            transform: scale(1.1);
        }

        @keyframes bounce-in {
            from {
                transform: scale(0);
                opacity: 0;
            }

            80% {
                transform: scale(1.1);
            }

            to {
                transform: scale(1);
                opacity: 1;
            }
        }

        /* ── ANIMATIONS ── */
        .fade-up {
            opacity: 0;
            transform: translateY(28px);
            transition: opacity .6s ease, transform .6s ease;
        }

        .fade-up.visible {
            opacity: 1;
            transform: translateY(0);
        }

        /* ── RESPONSIVE ── */
        @media (max-width: 860px) {
            .hero-inner {
                grid-template-columns: 1fr;
            }

            .hero-card {
                display: none;
            }

            .step:not(:last-child)::after {
                display: none;
            }

            .contact-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 540px) {
            nav {
                padding: 12px 4%;
            }

            .btn-nav-wa {
                display: none;
            }

            .hero h1 {
                font-size: 26px;
            }

            section {
                padding: 56px 4%;
            }

            .steps {
                flex-direction: column;
                gap: 24px;
            }

            .step {
                display: flex;
                align-items: flex-start;
                gap: 16px;
                text-align: left;
                padding: 0;
            }

            .step-num {
                flex-shrink: 0;
            }
        }
    </style>
</head>

<body>

    <!-- NAV -->
    <nav>
        <a class="nav-logo" href="#hero">
            <img src="https://pmb.cic.ac.id/assets/img/logo-no-text.png" alt="">
            <div class="nav-logo-text">
                Universitas Catur Insan Cendekia
                <span>#Kampus Teknologi AI</span>
            </div>
        </a>
        <div class="nav-cta">
            <a class="btn-nav-wa"
                href="https://api.whatsapp.com/send/?phone=6281216700519&text=halo+kak%2C+saya+ingin+bertanya+berkaitan+dengan+PMB+UCIC&type=phone_number&app_absent=0"
                target="_blank">
                💬 Tanya CS
            </a>
                            <a class="btn-nav-daftar" href="{{ route('pmb.register') }}">Daftar Sekarang</a>
                    </div>
    </nav>

    <!-- HERO -->
    <section class="hero" id="hero">
        <div class="hero-inner">
            <div class="hero-left">
                                    <div class="hero-badge"><span></span> PMB 2027/2028 –
                        Gelombang Early Bird dan Beasiswa Rektor TERBUKA</div>
                                <h1>Mulai Karir Cerdasmu di Era <em>Teknologi AI</em></h1>
                <p class="hero-sub">
                    Kuliah di UCIC Cirebon – kampus teknologi AI pertama di Cirebon. Dapatkan gelar sarjana sekaligus
                    bootcamp AI bersertifikat industri dalam satu paket terjangkau.
                </p>

                                    <div class="countdown-wrap">
                        <div class="countdown-label">⏳ Promo Gelombang Early Bird dan Beasiswa Rektor Berakhir Dalam</div>
                        <div class="countdown">
                            <div class="cd-box">
                                <div class="cd-num" id="cd-d">00</div>
                                <div class="cd-unit">Hari</div>
                            </div>
                            <div class="cd-box">
                                <div class="cd-num" id="cd-h">00</div>
                                <div class="cd-unit">Jam</div>
                            </div>
                            <div class="cd-box">
                                <div class="cd-num" id="cd-m">00</div>
                                <div class="cd-unit">Menit</div>
                            </div>
                            <div class="cd-box">
                                <div class="cd-num" id="cd-s">00</div>
                                <div class="cd-unit">Detik</div>
                            </div>
                        </div>
                    </div>
                
                <div class="hero-ctas">
                                            <a class="btn-primary" href="{{ route('pmb.register') }}">
                            🎓 Daftar Online Sekarang
                        </a>
                                        <a class="btn-wa"
                        href="https://api.whatsapp.com/send/?phone=6281216700519&text=halo+kak%2C+saya+ingin+bertanya+berkaitan+dengan+biaya+kuliah+di+UCIC&type=phone_number&app_absent=0"
                        target="_blank">
                        💬 Konsultasi Gratis
                    </a>
                </div>
            </div>

            <!-- Promo Card -->
            <div class="hero-card">
                <div class="discount-big">
                    <div class="pct">60%</div>
                    <div class="label">Diskon UKT</div>
                    <div class="sublabel">Khusus Pendaftaran Gelombang Early Bird dan Beasiswa Rektor</div>
                </div>
                <ul class="card-perks">
                    <li>Gelar Sarjana + Skill Premium AI & Robotik</li>
                    <li>Sertifikat Bootcamp diakui industri</li>
                    <li>Lab Gaming RAM 32GB, NVIDIA RTX 3060</li>
                    <li>Kelas AI, IoT & Robotik terintegrasi</li>
                    <li>Free akses Rakit AI (platform edukasi teknologi)</li>
                </ul>
                <div class="card-quota">⚠️ Sisa kuota: <strong>50 mahasiswa</strong> – jangan sampai kehabisan!</div>
                                    <a class="btn-full" href="{{ route('pmb.register') }}">🚀 Claim Diskon 60% Sekarang</a>
                            </div>
        </div>
    </section>

    <!-- STATS -->
    <div class="stats">
        <div class="stats-inner">
            <div class="stat">
                <div class="stat-num">60%</div>
                <div class="stat-label">Diskon UKT Gelombang Gelombang Early Bird dan Beasiswa Rektor</div>
            </div>
            <div class="stat">
                <div class="stat-num">9</div>
                <div class="stat-label">Program Studi Pilihan</div>
            </div>
            <div class="stat">
                <div class="stat-num">RTX&nbsp;3060</div>
                <div class="stat-label">Lab Gaming Spec</div>
            </div>
            <div class="stat">
                <div class="stat-num">100%</div>
                <div class="stat-label">Bootcamp AI Bersertifikat</div>
            </div>
            <div class="stat">
                <div class="stat-num">Cirebon</div>
                <div class="stat-label">Kampus Teknologi AI #1</div>
            </div>
        </div>
    </div>

    <!-- USP -->
    <section class="usp">
        <div class="usp-inner">
            <div class="usp-header fade-up">
                <div class="section-tag">Kenapa UCIC?</div>
                <h2 class="section-title">Kuliah atau Bootcamp?<br>di UCIC kamu <em>Dapat Keduanya!</em></h2>
                <p class="section-sub">Satu-satunya kampus di Cirebon yang mengintegrasikan pendidikan formal dengan
                    program bootcamp teknologi AI langsung dari industri.</p>
            </div>
            <div class="usp-grid">
                <div class="usp-card fade-up">
                    <div class="usp-icon">🤖</div>
                    <h3>Kurikulum AI & Teknologi Industri</h3>
                    <p>Belajar AI, IoT, Robotik, dan Pemrograman yang terintegrasi langsung dengan kebutuhan dunia kerja
                        masa kini.</p>
                </div>
                <div class="usp-card fade-up">
                    <div class="usp-icon">🎮</div>
                    <h3>Lab Gaming Kelas Dewa</h3>
                    <p>Lab komputer dengan spesifikasi gaming: RAM 32GB, AMD Ryzen 7, NVIDIA RTX 3060 untuk pengalaman
                        belajar maksimal.</p>
                </div>
                <div class="usp-card fade-up">
                    <div class="usp-icon">🏆</div>
                    <h3>Bootcamp AI Bersertifikat</h3>
                    <p>Seluruh mahasiswa mendapatkan bootcamp langsung dengan materi dan pengajar dari industri rekanan
                        berpengalaman.</p>
                </div>
                <div class="usp-card fade-up">
                    <div class="usp-icon">🌐</div>
                    <h3>Kolaborasi Internasional</h3>
                    <p>Seminar dan workshop internasional bersama universitas luar negeri untuk memperluas wawasan
                        global kamu.</p>
                </div>
                <div class="usp-card fade-up">
                    <div class="usp-icon">📺</div>
                    <h3>Fasilitas Kelas Dunia</h3>
                    <p>Ruang kelas dilengkapi Smart TV, AC, dan fasilitas berkelas untuk mendukung proses belajar yang
                        nyaman dan modern.</p>
                </div>
                <div class="usp-card fade-up">
                    <div class="usp-icon">🎓</div>
                    <h3>OCW & Mini Class Gratis</h3>
                    <p>Akses puluhan kelas online gratis dari dosen UCIC melalui Open CourseWare. Belajar kapan saja dan
                        di mana saja.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- PROGRAM STUDI -->
    <section id="prodi">
        <div class="prodi-inner">
            <div class="prodi-header fade-up">
                <div class="section-tag">Program Studi</div>
                <h2 class="section-title">Pilih Jurusan Favoritmu,<br><em>Masa Depanmu Dimulai Di Sini!</em></h2>
                <p class="section-sub">9 program studi yang siap mencetak generasi profesional dan inovator masa
                    depan.</p>
            </div>
            <div class="prodi-grid">
                <div class="prodi-card fade-up">
                    <span class="prodi-badge">S1</span>
                    <h3>Teknik Informatika</h3>
                    <p>Menjadi ahli teknologi informasi dan pengembangan software siap kerja di era digital.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
                <div class="prodi-card fade-up">
                    <span class="prodi-badge">S1</span>
                    <h3>Sistem Informasi</h3>
                    <p>Fokus pada perancangan dan pengelolaan sistem informasi modern untuk industri.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
                <div class="prodi-card fade-up">
                    <span class="prodi-badge">S1</span>
                    <h3>Desain Komunikasi Visual</h3>
                    <p>Mengembangkan talenta seni dan desain kreatif untuk industri media dan hiburan.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
                <!--  <div class="prodi-card fade-up">-->
                <!--    <span class="prodi-badge">D3</span>-->
                <!--    <h3>Manajemen Informatika</h3>-->
                <!--    <p>Diploma ahli madya di bidang teknologi informasi dan manajemen siap kerja.</p>-->
                <!--    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>-->
                <!--</div>-->
                <div class="prodi-card fade-up">
                    <span class="prodi-badge">S1</span>
                    <h3>Akuntansi</h3>
                    <p>Mencetak akuntan profesional dengan kemampuan analisis keuangan yang unggul.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
                <div class="prodi-card fade-up">
                    <span class="prodi-badge">S1</span>
                    <h3>Manajemen</h3>
                    <p>Mempersiapkan pemimpin bisnis masa depan dengan kurikulum manajemen komprehensif.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
                  <div class="prodi-card fade-up">
                    <span class="prodi-badge">S2</span>
                    <h3>Manajemen</h3>
                    <p>Mempersiapkan pemimpin bisnis masa depan dengan kurikulum manajemen komprehensif.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
                <div class="prodi-card fade-up">
                    <span class="prodi-badge">S1</span>
                    <h3>Bisnis Digital</h3>
                    <p>Mempersiapkan entrepreneur digital dan ahli strategi bisnis di era teknologi.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
                <div class="prodi-card fade-up">
                    <span class="prodi-badge">D3</span>
                    <h3>Manajemen Bisnis</h3>
                    <p>Tenaga ahli madya bidang manajemen dan operasional bisnis yang profesional.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
                <div class="prodi-card fade-up">
                    <span class="prodi-badge">D3</span>
                    <h3>Manajemen Informatika</h3>
                    <p>Tenaga ahli madya bidang manajemen untuk proyek di bidang informatika.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
                <div class="prodi-card fade-up">
                    <span class="prodi-badge">S1</span>
                    <h3>Pendidikan Kepelatihan Olahraga</h3>
                    <p>Mencetak pelatih olahraga profesional dan pendidik keolahragaan bersertifikasi.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
                <div class="prodi-card fade-up">
                    <span class="prodi-badge">S1</span>
                    <h3>Pendidikan Matematika</h3>
                    <p>Mencetak tenaga ahli dalam bidang Matematika.</p>
                    <a class="prodi-link" href="https://pmb.cic.ac.id/biaya" target="_blank">Lihat biaya →</a>
                </div>
            </div>
        </div>
    </section>

    <!-- ALUR PMB -->
    <section class="alur" id="alur">
        <div class="alur-inner">
            <div class="fade-up">
                <div class="section-tag">Alur PMB</div>
                <h2 class="section-title">Cara Daftar yang<br><em>Mudah & Cepat</em></h2>
                <p class="section-sub">Proses pendaftaran 100% online, selesai dalam hitungan menit.</p>
            </div>
            <div class="steps">
                <div class="step fade-up">
                    <div class="step-num">1</div>
                    <h4>Sosialisasi</h4>
                    <p>Kenali UCIC dan program unggulan</p>
                </div>
                <div class="step fade-up">
                    <div class="step-num">2</div>
                    <h4>Daftar Online</h4>
                    <p>Isi formulir di pmb.cic.ac.id</p>
                </div>
                <div class="step fade-up">
                    <div class="step-num">3</div>
                    <h4>Simulasi Ujian</h4>
                    <p>Ikuti ujian TPA online</p>
                </div>
                <div class="step fade-up">
                    <div class="step-num">4</div>
                    <h4>Lihat Hasil</h4>
                    <p>Cek pengumuman kelulusan</p>
                </div>
                <div class="step fade-up">
                    <div class="step-num">5</div>
                    <h4>Pembayaran</h4>
                    <p>Bayar dengan diskon 60%</p>
                </div>
                <div class="step fade-up">
                    <div class="step-num">6</div>
                    <h4>Upload Berkas</h4>
                    <p>Lengkapi dokumen persyaratan</p>
                </div>
            </div>
        </div>
    </section>

    <!-- TESTIMONI -->
    <section class="testi">
        <div class="testi-inner">
            <div class="testi-header fade-up">
                <div class="section-tag">Testimoni</div>
                <h2 class="section-title">Apa Kata Mahasiswa <em>UCIC?</em></h2>
                <p class="section-sub">Cerita nyata dari mahasiswa yang sudah membuktikan kualitas UCIC.</p>
            </div>
            <div class="testi-grid">
                <div class="testi-card fade-up">
                    <div class="testi-stars">★★★★★</div>
                    <p class="testi-text">"Daftar UCIC adalah keputusan terbaik! Dapat bootcamp AI langsung dari
                        praktisi industri, lab-nya juga keren banget. Langsung bisa praktek dari hari pertama kuliah."
                    </p>
                    <div class="testi-author">
                        <div class="testi-avatar" style="background: linear-gradient(135deg,#1A5FAB,#3276C3)">R</div>
                        <div>
                            <div class="testi-name">Rizky A.</div>
                            <div class="testi-prodi">S1 Teknik Informatika</div>
                        </div>
                    </div>
                </div>
                <div class="testi-card fade-up">
                    <div class="testi-stars">★★★★★</div>
                    <p class="testi-text">"Kuliah sambil dapat sertifikat bootcamp AI – mana ada kampus lain yang bisa
                        begini? Plus fasilitas lab gamenya keren abis. Worth it banget!"</p>
                    <div class="testi-author">
                        <div class="testi-avatar" style="background: linear-gradient(135deg,#D4881B,#F5A623)">S</div>
                        <div>
                            <div class="testi-name">Sari M.</div>
                            <div class="testi-prodi">S1 Sistem Informasi</div>
                        </div>
                    </div>
                </div>
                <div class="testi-card fade-up">
                    <div class="testi-stars">★★★★★</div>
                    <p class="testi-text">"Promonya memang ada, tapi yang bikin betah adalah kualitas dosennya dan
                        suasana kampusnya yang kondusif. Banyak proyek nyata yang bisa dipraktekin."</p>
                    <div class="testi-author">
                        <div class="testi-avatar" style="background: linear-gradient(135deg,#0D3B6E,#1A5FAB)">D</div>
                        <div>
                            <div class="testi-name">Dian P.</div>
                            <div class="testi-prodi">S1 Bisnis Digital</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA BANNER -->
    <section class="cta-banner">
        <div class="cta-inner fade-up">
            <div class="section-tag" style="background:rgba(245,166,35,.2);color:var(--gold)">Jangan Sampai Menyesal
            </div>
            <h2>Amankan Kursimu Sebelum<br>Promo <em>Berakhir!</em></h2>
            <p>Hanya 50 kursi tersisa dengan diskon UKT 60%. Ratusan pendaftar sudah bergabung – giliran kamu sekarang.
                Konsultasi gratis, tidak ada biaya daftar.</p>
            <div class="cta-buttons">
                <a class="btn-wa-big"
                    href="https://api.whatsapp.com/send/?phone=6281216700519&text=halo+kak%2C+saya+ingin+bertanya+berkaitan+dengan+biaya+kuliah+di+UCIC&type=phone_number&app_absent=0"
                    target="_blank">
                    💬 Chat CS Sekarang – GRATIS
                </a>
                <a class="btn-outline" href="{{ route('pmb.register') }}" target="_blank">
                    🎓 Daftar Online
                </a>
            </div>
        </div>
    </section>

    <!-- CONTACT -->
    <section id="kontak">
        <div class="contact-inner">
            <div class="contact-grid">
                <div class="contact-info fade-up">
                    <div class="section-tag">Hubungi Kami</div>
                    <h2>Masih Ada <em>Pertanyaan?</em></h2>
                    <p style="color:var(--muted);font-size:14px;line-height:1.7;margin-bottom:28px">Tim CS kami siap
                        membantu kamu 24 jam sehari. Konsultasi gratis, tanpa tekanan!</p>
                    <div class="contact-item">
                        <div class="contact-icon">📍</div>
                        <div class="contact-item-text">
                            <p>Alamat Kampus</p>
                            <strong>Jl. Kesambi No.202, Drajat, Kec. Kesambi, Kota Cirebon, Jawa Barat 45133</strong>
                        </div>
                    </div>
                    <div class="contact-item">
                        <div class="contact-icon">📞</div>
                        <div class="contact-item-text">
                            <p>Telepon</p>
                            <strong>(0231) 200418</strong>
                        </div>
                    </div>
                    <div class="contact-item">
                        <div class="contact-icon">✉️</div>
                        <div class="contact-item-text">
                            <p>Email</p>
                            <strong><a href="mailto:info@cic.ac.id">info@cic.ac.id</a></strong>
                        </div>
                    </div>
                    <div class="contact-item">
                        <div class="contact-icon">🌐</div>
                        <div class="contact-item-text">
                            <p>Website PMB</p>
                            <strong><a href="https://pmb.cic.ac.id"
                                    style="color:var(--blue)">pmb.cic.ac.id</a></strong>
                        </div>
                    </div>
                </div>
                <div class="fade-up">
                    <div class="wa-card">
                        <div class="wa-icon">💬</div>
                        <h3>Chat Langsung dengan CS</h3>
                        <p>Tanya apapun tentang pendaftaran, biaya kuliah, program studi, beasiswa, dan fasilitas
                            kampus. Respon cepat!</p>
                        <a class="btn-wa-card"
                            href="https://api.whatsapp.com/send/?phone=6281216700519&text=halo+kak%2C+saya+ingin+bertanya+berkaitan+dengan+PMB+UCIC+2025&type=phone_number&app_absent=0"
                            target="_blank">
                            💬 Hubungi via WhatsApp
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- FOOTER -->
    <footer>
        <div class="footer-inner">
            <div class="footer-top">
                <div class="footer-brand">
                    <a class="nav-logo" href="#hero">
                        <img src="https://pmb.cic.ac.id/assets/img/logo-no-text.png" alt="">
                        <div class="nav-logo-text" style="color:#fff">
                            Universitas Catur Insan Cendekia
                            <span>#Kampus Teknologi AI</span>
                        </div>
                    </a>
                    <p>Kampus teknologi AI dan kreatif yang progresif di Cirebon. Kuliah + Bootcamp dalam satu paket
                        terjangkau.</p>
                </div>
                <div class="footer-col">
                    <h4>Program Studi</h4>
                    <a href="https://pmb.cic.ac.id/biaya">S1 Teknik Informatika</a>
                    <a href="https://pmb.cic.ac.id/biaya">S1 Sistem Informasi</a>
                    <a href="https://pmb.cic.ac.id/biaya">S1 Desain Komunikasi Visual</a>
                    <a href="https://pmb.cic.ac.id/biaya">S1 Bisnis Digital</a>
                    <a href="https://pmb.cic.ac.id/biaya">S1 Akuntansi</a>
                    <a href="https://pmb.cic.ac.id/biaya">Lihat Semua Prodi</a>
                </div>
                <div class="footer-col">
                    <h4>PMB</h4>
                    <a href="{{ route('pmb.register') }}">Daftar Online</a>
                    <a href="https://pmb.cic.ac.id/biaya">Info Biaya & Beasiswa</a>
                    <a href="{{ url('/pmb/katalog') }}">Katalog Prodi</a>
                    <a href="https://miniclass.cic.ac.id">Mini Class AI</a>
                    <a href="#alur">Alur Pendaftaran</a>
                </div>
                <div class="footer-col">
                    <h4>Kontak</h4>
                    <a href="tel:02312004188">(0231) 200418</a>
                    <a href="mailto:info@cic.ac.id">info@cic.ac.id</a>
                    <a href="https://api.whatsapp.com/send/?phone=6281216700519" target="_blank">WhatsApp CS</a>
                    <a href="https://pmb.cic.ac.id">pmb.cic.ac.id</a>
                </div>
            </div>
            <div class="footer-bottom">
                <span>© 2025 Universitas Catur Insan Cendekia (UCIC). All rights reserved.</span>
                <span>Jl. Kesambi No.202, Cirebon, Jawa Barat 45133</span>
            </div>
        </div>
    </footer>

    <!-- FLOATING WA -->
    <a class="float-wa"
        href="https://api.whatsapp.com/send/?phone=6281216700519&text=halo+kak%2C+saya+ingin+bertanya+berkaitan+dengan+PMB+UCIC+2025&type=phone_number&app_absent=0"
        target="_blank" title="Chat WhatsApp CS UCIC">💬</a>

    <script>
                    // ── Countdown Timer ──
            const countdownTarget = new Date('2026-12-31T23:59:59');

            function updateCountdown() {
                const target = countdownTarget;
                const now = new Date();
                let diff = target - now;
                if (diff < 0) diff = 0;

                const d = Math.floor(diff / 86400000);
                const h = Math.floor((diff % 86400000) / 3600000);
                const m = Math.floor((diff % 3600000) / 60000);
                const s = Math.floor((diff % 60000) / 1000);

                document.getElementById('cd-d').textContent = String(d).padStart(2, '0');
                document.getElementById('cd-h').textContent = String(h).padStart(2, '0');
                document.getElementById('cd-m').textContent = String(m).padStart(2, '0');
                document.getElementById('cd-s').textContent = String(s).padStart(2, '0');
            }
            updateCountdown();
            setInterval(updateCountdown, 1000);
        
        // ── Scroll reveal ──
        const observer = new IntersectionObserver(entries => {
            entries.forEach((e, i) => {
                if (e.isIntersecting) {
                    setTimeout(() => e.target.classList.add('visible'), i * 80);
                    observer.unobserve(e.target);
                }
            });
        }, {
            threshold: 0.12
        });

        document.querySelectorAll('.fade-up').forEach(el => observer.observe(el));
    </script>
</body>

</html>
