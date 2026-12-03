@extends('site.layout')

@section('title', 'Spa & wellness booking')
@section('description', 'Discover spa and wellness services in Nepal, check availability, and manage your appointments with Charuway.')

@section('content')
<section class="hero">
    <div class="container hero-grid">
        <div>
            <p class="eyebrow">Spa & wellness in Nepal</p>
            <h1>Make time for wellness.</h1>
            <p class="intro">Discover spa and wellness services, find an appointment that fits your schedule, and manage your bookings in the Charuway app.</p>
            <a class="button" href="#how-it-works">See how it works</a>
        </div>
        <img
            class="hero-image"
            src="{{ asset('site/nepal-spa.jpg') }}"
            alt="Spa towels, a candle, and a frangipani beside a view of a Nepalese temple and the Himalayas."
            width="1024"
            height="500"
            fetchpriority="high"
        >
    </div>
</section>

<section class="container guide" id="how-it-works" aria-labelledby="guide-title">
    <h2 id="guide-title">From finding a spa to booking a visit</h2>
    <div class="steps">
        <article>
            <h3>Explore services</h3>
            <p>Browse wellness businesses and their services. Save your favourites so you can find them again.</p>
        </article>
        <article>
            <h3>Request a time</h3>
            <p>Check available dates and times, choose a service, and send a booking request.</p>
        </article>
        <article>
            <h3>Manage your visit</h3>
            <p>Follow booking updates in the app, check out when payment is due, and leave a review after your visit.</p>
        </article>
    </div>
</section>
@endsection
