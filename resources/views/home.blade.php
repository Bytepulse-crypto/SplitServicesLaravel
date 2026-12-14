@extends('layouts.app')

@section('content')
{{-- HERO: brand-first, full-bleed image, one CTA group --}}
<section class="hero" data-parallax-root>
    <div class="hero-media" data-parallax-layer="0.25">
        <img src="{{ asset('images/hero.jpg') }}" alt="Split Services technician standing beside mounted air conditioning units" class="hero-img">
        <div class="hero-veil"></div>
    </div>

    <div class="hero-content">
        <p class="hero-brand hero-in">Split Services</p>
        <h1 class="hero-title hero-in">
            <span class="title-line">Cool air.</span>
            <span class="title-line title-accent">Expert hands.</span>
        </h1>
        <p class="hero-lead hero-in">
            Reliable AC installation, repair, and maintenance for homes and businesses across Islamabad &amp; Rawalpindi.
        </p>
        <div class="hero-actions hero-in">
            <a href="#contact" class="btn btn-primary btn-lg magnetic">Book AC Service</a>
            <a href="{{ \App\Support\WhatsApp::url(config('split.phone_wa')) }}" class="btn btn-ghost btn-lg magnetic" target="_blank" rel="noopener">WhatsApp Us</a>
        </div>
    </div>

    <div class="hero-scroll" aria-hidden="true">
        <span>Scroll</span>
        <div class="scroll-line"></div>
    </div>
</section>

{{-- Trust strip --}}
<section class="trust-strip">
    <div class="trust-track">
        <div class="trust-item"><strong>5.0</strong><span>Google Rating</span></div>
        <div class="trust-item"><strong>19</strong><span>Google Reviews</span></div>
        <div class="trust-item"><strong>ISB + RWP</strong><span>Service Area</span></div>
        <div class="trust-item"><strong>Pro Team</strong><span>Customer Focused</span></div>
    </div>
</section>

{{-- Services --}}
<section class="section services" id="services">
    <div class="section-head reveal" data-reveal>
        <p class="eyebrow">What We Do</p>
        <h2>Complete AC Services</h2>
        <p class="section-lead">From routine servicing to installation and repairs — professional local support when you need it.</p>
    </div>

    <div class="service-stage">
        @php
            $services = [
                ['title' => 'AC Installation', 'desc' => 'Professional installation for split and compatible air-conditioning systems.', 'icon' => 'install'],
                ['title' => 'AC Repair', 'desc' => 'Troubleshooting and repair for common AC issues.', 'icon' => 'repair'],
                ['title' => 'AC Service', 'desc' => 'Routine servicing to keep your AC performing efficiently.', 'icon' => 'service'],
                ['title' => 'AC Cleaning', 'desc' => 'Professional cleaning to improve cleanliness and airflow.', 'icon' => 'clean'],
                ['title' => 'AC Maintenance', 'desc' => 'Preventive maintenance for more reliable operation.', 'icon' => 'maintain'],
                ['title' => 'Commercial AC', 'desc' => 'AC support for offices, shops, and commercial spaces.', 'icon' => 'commercial'],
            ];
        @endphp
        @foreach($services as $i => $service)
            <article class="service-tile tilt reveal" data-reveal data-tilt style="--i: {{ $i }}">
                <div class="tile-glow"></div>
                <div class="tile-icon" data-icon="{{ $service['icon'] }}">
                    @include('partials.icons', ['name' => $service['icon']])
                </div>
                <h3>{{ $service['title'] }}</h3>
                <p>{{ $service['desc'] }}</p>
                <a href="#contact" class="tile-link">Book this service →</a>
            </article>
        @endforeach
    </div>
</section>

{{-- Visual break --}}
<section class="visual-break" data-parallax-root>
    <div class="visual-break-media" data-parallax-layer="0.15">
        <img src="{{ asset('images/service-1.jpg') }}" alt="HVAC technician inspecting an outdoor AC unit during maintenance">
    </div>
    <div class="visual-break-copy reveal" data-reveal>
        <p class="stat-big">5.0</p>
        <p class="stat-label">from 19 Google Reviews</p>
        <p class="stat-quote">Cooperative, friendly, and professional — that's the standard we bring to every job.</p>
    </div>
</section>

{{-- Why us --}}
<section class="section why" id="why">
    <div class="why-layout">
        <div class="why-copy reveal" data-reveal>
            <p class="eyebrow">The Split Services Difference</p>
            <h2>Why Choose Split Services?</h2>
            <p class="section-lead">Customers describe our team as cooperative, friendly, and professional.</p>
            <ul class="why-list">
                <li>
                    <strong>Experienced &amp; Professional Team</strong>
                    <span>Cooperative and expert — praised on every visit.</span>
                </li>
                <li>
                    <strong>Customer-Focused Service</strong>
                    <span>Friendly, helpful, and smooth from start to finish.</span>
                </li>
                <li>
                    <strong>Highly Rated</strong>
                    <span>A 5.0 rating from 19 Google reviews.</span>
                </li>
                <li>
                    <strong>Local Service</strong>
                    <span>Across Islamabad and Rawalpindi.</span>
                </li>
                <li>
                    <strong>Straightforward Process</strong>
                    <span>Easy booking and clear communication.</span>
                </li>
            </ul>
        </div>
        <div class="why-visual reveal" data-reveal data-tilt>
            <div class="photo-stack">
                <img src="{{ asset('images/install.jpg') }}" alt="Technician installing an air conditioning unit" class="stack-a">
                <img src="{{ asset('images/maintain.jpg') }}" alt="Technician performing maintenance on an air conditioning unit" class="stack-b">
                <div class="float-badge">
                    <span>★ 5.0</span>
                    <small>Google</small>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- How it works --}}
<section class="section process" id="process">
    <div class="section-head reveal" data-reveal>
        <p class="eyebrow">How It Works</p>
        <h2>Getting AC Service Is Simple</h2>
        <p class="section-lead">Call, WhatsApp, or book online — we'll take it from there.</p>
    </div>
    <ol class="process-rail">
        @foreach([
            ['Contact Us', 'Call, WhatsApp, or submit a service request.'],
            ['Tell Us What You Need', 'Describe your AC issue or service requirement.'],
            ['Service Arrangements', 'Confirm the relevant details and availability.'],
            ['Get Your AC Service', 'Our team handles the agreed service professionally.'],
        ] as $i => $step)
            <li class="process-step reveal" data-reveal style="--i: {{ $i }}">
                <span class="step-num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                <h3>{{ $step[0] }}</h3>
                <p>{{ $step[1] }}</p>
            </li>
        @endforeach
    </ol>
</section>

{{-- Reviews --}}
<section class="section reviews" id="reviews">
    <div class="section-head reveal" data-reveal>
        <p class="eyebrow">Customer Reviews</p>
        <h2>What Our Customers Say</h2>
        <p class="section-lead">★ 5.0 · 19 Google Reviews</p>
    </div>
    <div class="review-marquee" data-marquee>
        <div class="marquee-track">
            @php
                $reviews = [
                    ['I had an amazing experience at Split Services. From the moment I walked in, the staff was friendly and helpful. The whole process was smooth. Highly recommend!', 'Sardar Hamid'],
                    ['Really cooperative and expert team.', 'Abdul Wahab Shamoon'],
                    ['Wonderfull experience with split service.', 'Mubashir Chohan'],
                    ['Very corporative team.', 'Sajid Punjkosi'],
                ];
            @endphp
            @foreach(array_merge($reviews, $reviews) as $review)
                <blockquote class="review-card">
                    <div class="stars">★★★★★</div>
                    <p>“{{ $review[0] }}”</p>
                    <footer>
                        <span class="avatar">{{ substr($review[1], 0, 1) }}</span>
                        <div>
                            <cite>{{ $review[1] }}</cite>
                            <small>Google Review</small>
                        </div>
                    </footer>
                </blockquote>
            @endforeach
        </div>
    </div>
</section>

{{-- Areas --}}
<section class="section areas" id="areas">
    <div class="section-head reveal" data-reveal>
        <p class="eyebrow">Where We Work</p>
        <h2>AC Services Across Islamabad &amp; Rawalpindi</h2>
        <p class="section-lead">Homes, offices, and commercial spaces — we've got your area covered.</p>
    </div>
    <div class="area-grid">
        <article class="area-card tilt reveal" data-reveal data-tilt>
            <div class="area-map" aria-hidden="true">ISB</div>
            <h3>Islamabad</h3>
            <p>AC Service Available</p>
            <a href="#contact" class="btn btn-ghost btn-sm">Check Availability</a>
        </article>
        <article class="area-card tilt reveal" data-reveal data-tilt>
            <div class="area-map" aria-hidden="true">RWP</div>
            <h3>Rawalpindi</h3>
            <p>AC Service Available</p>
            <a href="#contact" class="btn btn-ghost btn-sm">Check Availability</a>
        </article>
    </div>
</section>

{{-- Mid CTA --}}
<section class="mid-cta reveal" data-reveal>
    <div class="mid-cta-bg">
        <img src="{{ asset('images/service-2.jpg') }}" alt="">
    </div>
    <div class="mid-cta-inner">
        <p class="eyebrow">Professional AC Care</p>
        <h2>Keep Your AC Performing at Its Best</h2>
        <p>Routine servicing, troubleshooting, cleaning, or installation — Split Services makes it easy.</p>
        <a href="#contact" class="btn btn-primary btn-lg magnetic">Request Service</a>
    </div>
</section>

{{-- FAQ --}}
<section class="section faq" id="faq">
    <div class="section-head reveal" data-reveal>
        <p class="eyebrow">FAQ</p>
        <h2>Frequently Asked Questions</h2>
        <p class="section-lead">Answers to common questions about our AC services.</p>
    </div>
    <div class="faq-list">
        @foreach([
            ['What AC services does Split Services provide?', 'We provide air-conditioning installation, repair, routine servicing, cleaning, and preventive maintenance for residential and commercial spaces in Islamabad and Rawalpindi.'],
            ['Do you provide AC repair in Islamabad?', 'Yes. Split Services provides AC repair across Islamabad for homes, offices, and businesses.'],
            ['Do you provide AC service in Rawalpindi?', 'Yes. We offer AC servicing and related support throughout the Rawalpindi area.'],
            ['How do I book AC service?', 'Call, WhatsApp, or submit a service request through the contact form below. Tell us what you need and we will arrange the next steps.'],
            ['Where are you located?', 'We are a local AC service business serving the Islamabad and Rawalpindi area. Reach out through the contact form and we will confirm availability for your location.'],
        ] as $item)
            <details class="faq-item reveal" data-reveal>
                <summary>{{ $item[0] }}</summary>
                <p>{{ $item[1] }}</p>
            </details>
        @endforeach
    </div>
</section>

{{-- Contact --}}
<section class="section contact" id="contact">
    <div class="contact-shell reveal" data-reveal>
        <div class="contact-copy">
            <p class="eyebrow">Ready to Get Your AC Serviced?</p>
            <h2>Book professional AC support today</h2>
            <p>Quick arrangements, cooperative team, Islamabad &amp; Rawalpindi coverage.</p>
            <ul class="contact-points">
                <li><a href="tel:{{ config('split.phone_tel') }}">{{ config('split.phone_display') }}</a></li>
                <li>Repair · Service · Installation · Maintenance</li>
                <li>★ 5.0 Rating · 19 Google Reviews</li>
                <li>Homes, offices &amp; commercial spaces</li>
            </ul>
            <div class="hero-actions">
                <a href="{{ \App\Support\WhatsApp::url(config('split.phone_wa')) }}" class="btn btn-primary magnetic" target="_blank" rel="noopener">WhatsApp Us</a>
                <a href="tel:{{ config('split.phone_tel') }}" class="btn btn-ghost magnetic">Call Now</a>
            </div>
        </div>
        <form class="contact-form" action="{{ route('service-requests.store') }}" method="post">
            @csrf
            <label>
                <span>Name</span>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="Your name" autocomplete="name">
                @error('name')<small class="field-error">{{ $message }}</small>@enderror
            </label>
            <label>
                <span>Phone</span>
                <input type="tel" name="phone" value="{{ old('phone') }}" required placeholder="03XX XXXXXXX" autocomplete="tel">
                @error('phone')<small class="field-error">{{ $message }}</small>@enderror
            </label>
            <label>
                <span>Service needed</span>
                <select name="service" required>
                    <option value="">Select a service</option>
                    @foreach (['AC Installation', 'AC Repair', 'AC Service', 'AC Cleaning', 'AC Maintenance', 'Commercial AC'] as $service)
                        <option value="{{ $service }}" @selected(old('service') === $service)>{{ $service }}</option>
                    @endforeach
                </select>
                @error('service')<small class="field-error">{{ $message }}</small>@enderror
            </label>
            <label>
                <span>Area</span>
                <select name="area" required>
                    <option value="">Select area</option>
                    @foreach (['Islamabad', 'Rawalpindi'] as $area)
                        <option value="{{ $area }}" @selected(old('area') === $area)>{{ $area }}</option>
                    @endforeach
                </select>
                @error('area')<small class="field-error">{{ $message }}</small>@enderror
            </label>
            <label class="full">
                <span>Message</span>
                <textarea name="message" rows="3" placeholder="Describe your AC issue or request">{{ old('message') }}</textarea>
                @error('message')<small class="field-error">{{ $message }}</small>@enderror
            </label>
            <button type="submit" class="btn btn-primary btn-lg full">Send Service Request</button>
            @if (session('request_sent'))
                <p class="form-note">Thanks. Your Split Services request number is <strong>{{ session('request_number') }}</strong>. Save this number. If you contact us again, share it and we can open your request.</p>
            @endif
        </form>
    </div>
</section>
@endsection
