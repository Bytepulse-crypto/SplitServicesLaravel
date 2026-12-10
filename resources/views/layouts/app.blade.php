<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Split Services — Professional AC installation, repair, servicing, cleaning and maintenance across Islamabad & Rawalpindi. Rated 5.0 on Google.">
    <title>@yield('title', 'Split Services — Reliable AC Services in Islamabad & Rawalpindi')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Syne:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">
    @stack('head')
</head>
<body>
    <div class="noise" aria-hidden="true"></div>
    <div class="orb orb-a" aria-hidden="true"></div>
    <div class="orb orb-b" aria-hidden="true"></div>
    <div class="orb orb-c" aria-hidden="true"></div>

    <header class="site-header" id="top">
        <div class="top-bar">
            <span class="rating-chip">★ 5.0 Rated · 19 Google Reviews</span>
            <span class="area-chip">Serving Islamabad &amp; Rawalpindi</span>
        </div>
        <nav class="nav">
            <a class="brand" href="{{ url('/') }}">
                <img src="{{ asset('images/logo-full.png') }}" alt="Split Services" class="brand-logo">
            </a>
            <button class="nav-toggle" type="button" aria-label="Toggle menu" aria-expanded="false" data-nav-toggle>
                <span></span><span></span><span></span>
            </button>
            <div class="nav-links" data-nav-panel>
                <a href="#services">Services</a>
                <a href="#why">Why Us</a>
                <a href="#reviews">Reviews</a>
                <a href="#areas">Areas</a>
                <a href="#faq">FAQ</a>
                <a href="#contact" class="nav-cta">Book Service</a>
            </div>
        </nav>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="footer-grid">
            <div class="footer-brand">
                <div class="brand footer-logo">
                    <img src="{{ asset('images/logo-full.png') }}" alt="Split Services" class="brand-logo">
                </div>
                <p>Professional air-conditioning services for homes, offices, and businesses across Islamabad &amp; Rawalpindi.</p>
                <p class="footer-rating">★ 5.0 Rating · 19 Google Reviews</p>
            </div>
            <div>
                <h4>Services</h4>
                <ul>
                    <li><a href="#services">AC Installation</a></li>
                    <li><a href="#services">AC Repair</a></li>
                    <li><a href="#services">AC Service &amp; Servicing</a></li>
                    <li><a href="#services">AC Cleaning</a></li>
                    <li><a href="#services">AC Maintenance</a></li>
                    <li><a href="#services">Commercial AC Services</a></li>
                </ul>
            </div>
            <div>
                <h4>Company</h4>
                <ul>
                    <li><a href="#top">Home</a></li>
                    <li><a href="#services">Services</a></li>
                    <li><a href="#why">About</a></li>
                    <li><a href="#reviews">Reviews</a></li>
                    <li><a href="#areas">Service Areas</a></li>
                    <li><a href="#contact">Contact</a></li>
                    <li><a href="#faq">FAQ</a></li>
                    <li><a href="{{ route('login') }}">Admin</a></li>
                </ul>
            </div>
            <div>
                <h4>Get in Touch</h4>
                <p>Serving Islamabad &amp; Rawalpindi, Pakistan</p>
                <p><a href="tel:{{ config('split.phone_tel') }}">{{ config('split.phone_display') }}</a></p>
                <div class="footer-actions">
                    <a href="#contact" class="btn btn-primary btn-sm">Book AC Service</a>
                    <a href="{{ \App\Support\WhatsApp::url(config('split.phone_wa')) }}" class="btn btn-ghost btn-sm" target="_blank" rel="noopener">WhatsApp Us</a>
                    <a href="tel:{{ config('split.phone_tel') }}" class="btn btn-ghost btn-sm">Call Now</a>
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            <p>© {{ date('Y') }} Split Services. All rights reserved.</p>
            <p>AC Services in Islamabad &amp; Rawalpindi</p>
        </div>
    </footer>

    <a href="{{ \App\Support\WhatsApp::url(config('split.phone_wa')) }}" class="float-wa" target="_blank" rel="noopener" aria-label="WhatsApp {{ config('split.phone_display') }}">
        <svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.85 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
    </a>

    <script src="{{ asset('js/site.js') }}" defer></script>
    @stack('scripts')
</body>
</html>
