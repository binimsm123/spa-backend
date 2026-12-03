@extends('site.layout')

@section('title', 'Privacy Policy')
@section('description', 'Learn how Charuway handles information when you browse, make appointments, or use the app.')

@section('content')
<article class="container policy">
    <header>
        <h1>Privacy Policy</h1>
        <p class="intro">This policy explains how Charuway handles personal information when you use our website and spa and wellness booking app.</p>
    </header>

    <section>
        <h2>Information we collect</h2>
        <ul>
            <li><strong>Account and profile.</strong> Your name, email address, mobile number, and the profile details you provide, such as a photo, address, or location. If a feature requires identity or business verification, we collect the information and documents you submit for that purpose.</li>
            <li><strong>Bookings and account activity.</strong> Booking requests, appointments, cancellations, reviews, favourites, and activity related to offers, referrals, and rewards.</li>
            <li><strong>Payments.</strong> Transaction details such as the amount, payment method, reference, and status. When you use an external payment provider, it handles the information you enter on its checkout page under its own privacy policy.</li>
            <li><strong>Notifications and service logs.</strong> If you register for push notifications, we use a device token to deliver them. Our systems may record technical information and activity needed to operate, troubleshoot, and secure the service.</li>
        </ul>
    </section>

    <section>
        <h2>How we use information</h2>
        <p>We use it to manage and verify accounts, show relevant services when you provide a location, arrange appointments, process payments, deliver booking updates, administer rewards, and respond to support requests. We also use information to investigate misuse, resolve disputes, and meet legal obligations.</p>
    </section>

    <section>
        <h2>When we share information</h2>
        <p>The wellness business you book with receives information needed to manage your appointment. Reviews you submit may be displayed to businesses or app users. Service providers that support hosting, communications, push notifications, and payments receive information needed to perform their services. We may also disclose information when legally required or to protect the rights and safety of users and the service.</p>
    </section>

    <section>
        <h2>Retention and security</h2>
        <p>We keep information as needed to provide the service and maintain account and transaction records. Some records may need to be kept for accounting, legal obligations, dispute resolution, or fraud prevention. We use access controls to limit who can access account information.</p>
    </section>

    <section>
        <h2>Your choices and requests</h2>
        <p>You can update available profile details in the app and manage push notifications in your device settings. To request access to, correction of, or deletion of your information or account, contact Charuway. We may need to verify your identity before acting on a request, and applicable law may require us to retain certain records.</p>
        @if ($email = config('public_site.privacy_email'))
            <p>For privacy questions or requests, email <a href="mailto:{{ $email }}">{{ $email }}</a>.</p>
        @endif
    </section>

    <section>
        <h2>Changes to this policy</h2>
        <p>We publish updates to this policy on this page.</p>
    </section>
</article>
@endsection
