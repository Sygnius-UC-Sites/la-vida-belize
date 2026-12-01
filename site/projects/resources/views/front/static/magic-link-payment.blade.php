@extends('front.layouts.brad')

@section('title',       $cms->meta_title    ?? 'Complete Your Payment')
@section('keywords',    $cms->meta_keywords ?? '')
@section('description', $cms->meta_description ?? '')
@section('body-class', 'page booking-page magic-link-payment-body')

@section('head')
    @include('front.partials.booking-funnel-head')
@endsection

@php
    // Stripe publishable key (property override falls back to global setting).
    $stripePublishableKey = ($property && $property->stripe_publish_key)
        ? $property->stripe_publish_key
        : \ModelHelper::getDataFromSetting('stripe_publish_key');

    $bookingTotal = (float)($booking->total_amount ?? $booking->gross_amount ?? 0);
    $totalDue = \App\Services\Payments\DirectPaymentSchedule::amountDueForBooking($booking);
    if ($totalDue <= 0) {
        $totalDue = $bookingTotal;
    }
    $scheduleRows = \App\Services\Payments\DirectPaymentSchedule::scheduleFromBooking($booking);
@endphp

@section('content')

<section class="magic-link-payment" style="padding:40px 0;">
    <div class="container">

        <h1 style="margin-bottom:8px;">{{ $cms->name ?? 'Complete Your Payment' }}</h1>
        <p style="margin-bottom:24px;color:#555;">
            {{ Helper::label($cms ?? $data ?? null, 'label_001', 'Your booking request for') }} <strong>{{ $property->name ?? 'this property' }}</strong> {{ Helper::label($cms ?? $data ?? null, 'label_002', 'has been approved.
            Please complete the payment below to confirm your reservation.') }}
        </p>

        <div class="magic-link-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:32px;">

            <!-- Left: Booking summary -->
            <div class="magic-link-summary">
                <h3>{{ Helper::label($cms ?? $data ?? null, 'label_003', 'Booking summary') }}</h3>
                <table style="width:100%;border-collapse:collapse;margin-bottom:16px;">
                    <tr>
                        <td style="padding:6px 0;"><strong>{{ Helper::label($cms ?? $data ?? null, 'label_004', 'Property') }}</strong></td>
                        <td style="padding:6px 0;text-align:right;">{{ $property->name ?? '—' }}</td>
                    </tr>
                    @if($booking->checkin && $booking->checkout)
                        <tr>
                            <td style="padding:6px 0;"><strong>{{ Helper::label($cms ?? $data ?? null, 'label_005', 'Check-in') }}</strong></td>
                            <td style="padding:6px 0;text-align:right;">{{ \Carbon\Carbon::parse($booking->checkin)->format('M j, Y') }}</td>
                        </tr>
                        <tr>
                            <td style="padding:6px 0;"><strong>{{ Helper::label($cms ?? $data ?? null, 'label_006', 'Check-out') }}</strong></td>
                            <td style="padding:6px 0;text-align:right;">{{ \Carbon\Carbon::parse($booking->checkout)->format('M j, Y') }}</td>
                        </tr>
                    @endif
                    @if($booking->total_night)
                        <tr>
                            <td style="padding:6px 0;"><strong>{{ Helper::label($cms ?? $data ?? null, 'label_007', 'Nights') }}</strong></td>
                            <td style="padding:6px 0;text-align:right;">{{ $booking->total_night }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td style="padding:6px 0;"><strong>{{ Helper::label($cms ?? $data ?? null, 'label_008', 'Guests') }}</strong></td>
                        <td style="padding:6px 0;text-align:right;">
                            {{ $booking->total_guests ?? ($booking->adults + (int)$booking->child) }}
                            ({{ $booking->adults ?? 0 }} {{ Helper::label($cms ?? $data ?? null, 'label_009', 'adults') }}
                            @if(($booking->child ?? 0) > 0), {{ $booking->child }} {{ Helper::label($cms ?? $data ?? null, 'label_010', 'children') }} @endif)
                        </td>
                    </tr>
                    @if($booking->total_pets)
                        <tr>
                            <td style="padding:6px 0;"><strong>{{ Helper::label($cms ?? $data ?? null, 'label_011', 'Pets') }}</strong></td>
                            <td style="padding:6px 0;text-align:right;">{{ $booking->total_pets }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td style="padding:8px 0;border-top:2px solid #333;"><strong>{{ Helper::label($cms ?? $data ?? null, 'label_012', 'Booking total') }}</strong></td>
                        <td style="padding:8px 0;border-top:2px solid #333;text-align:right;">
                            ${{ number_format($bookingTotal, 2) }}
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:10px 0;font-weight:bold;font-size:1.1em;">{{ Helper::label($cms ?? $data ?? null, 'label_013', 'Due today') }}</td>
                        <td style="padding:10px 0;border-top:2px solid #333;font-weight:bold;font-size:1.1em;text-align:right;">
                            ${{ number_format($totalDue, 2) }}
                        </td>
                    </tr>
                </table>

                @if(!empty($scheduleRows))
                    <div style="border:1px solid #e5e7eb;border-radius:6px;padding:12px;margin-bottom:16px;background:#fafafa;">
                        <strong>{{ Helper::label($cms ?? $data ?? null, 'label_014', 'Payment schedule') }}</strong>
                        <ul style="margin:8px 0 0;padding-left:18px;">
                            @foreach($scheduleRows as $row)
                                <li>
                                    {{ $row['date_due'] ? \Carbon\Carbon::parse($row['date_due'])->format('M j, Y') : ($row['label'] ?? 'Payment') }}
                                    — ${{ number_format((float) $row['amount'], 2) }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div style="background:#f6f6f6;padding:12px;border-radius:6px;">
                    <p style="margin:0;"><strong>{{ Helper::label($cms ?? $data ?? null, 'label_015', 'Reservation under:') }}</strong> {{ $booking->name }}</p>
                    <p style="margin:4px 0 0;"><strong>{{ Helper::label($cms ?? $data ?? null, 'label_016', 'Email:') }}</strong> {{ $booking->email }}</p>
                    @if($booking->mobile)
                        <p style="margin:4px 0 0;"><strong>{{ Helper::label($cms ?? $data ?? null, 'label_017', 'Phone:') }}</strong> {{ $booking->mobile }}</p>
                    @endif
                </div>
            </div>

            <!-- Right: Payment method picker -->
            <div class="magic-link-pay">
                <h3>{{ Helper::label($cms ?? $data ?? null, 'label_018', 'Payment method') }}</h3>

                @php
                    $gatewayCount = count($enabledGateways);
                @endphp

                @if($gatewayCount === 0)
                    <div style="border:1px solid #c33;background:#fee;padding:12px;border-radius:6px;margin-bottom:12px;">
                        {{ Helper::label($cms ?? $data ?? null, 'label_019', 'No payment gateway is currently enabled. Please contact us to complete your payment.') }}
                    </div>
                    <p>
                        <a href="{{ app(\App\Services\SiteContent::class)->systemLink($cms ?? $data ?? null, 'navigation_contact_url', url('contact-us')) }}" style="color:#1a73e8;">{{ Helper::label($cms ?? $data ?? null, 'label_020', 'Contact us') }} &rarr;</a>
                    </p>
                @else
                    <form id="magic-link-form" onsubmit="return false;">
                        @csrf
                        <input type="hidden" name="booking_id" value="{{ $booking->id }}">

                        @if($gatewayCount > 1)
                            <div style="margin-bottom:16px;">
                                <p style="margin-bottom:8px;">{{ Helper::label($cms ?? $data ?? null, 'label_021', 'Choose how you\'d like to pay:') }}</p>
                                @foreach($enabledGateways as $gw)
                                    <label style="display:block;margin:6px 0;padding:10px;border:1px solid #ccc;border-radius:6px;cursor:pointer;">
                                        <input type="radio" name="payment_method" value="{{ $gw }}" required {{ $loop->first ? 'checked' : '' }}>
                                        {{ ucfirst($gw) }}
                                    </label>
                                @endforeach
                            </div>
                        @else
                            {{-- Single-gateway path. We don't print "Payment via Stripe" above the
                                 card form — the card field itself is the UI. For non-card single
                                 gateways (PayPal / Authorize hosted / Square hosted) where there's
                                 no inline form to display, we still show a one-line label so the
                                 guest knows what to expect when they hit Pay. --}}
                            <input type="hidden" name="payment_method" value="{{ $enabledGateways[0] }}">
                            @if($enabledGateways[0] !== 'stripe')
                                <p style="color:#555;margin-bottom:16px;">{{ Helper::label($cms ?? $data ?? null, 'label_022', 'You\'ll complete payment through') }} <strong>{{ ucfirst($enabledGateways[0]) }}</strong>.</p>
                            @endif
                        @endif

                        {{-- Stripe Elements card field — visible only when stripe is the selected method. --}}
                        <div id="stripe-card-area" style="margin-bottom:16px;{{ in_array('stripe', $enabledGateways) ? '' : 'display:none;' }}">
                            <label style="display:block;margin-bottom:6px;">{{ Helper::label($cms ?? $data ?? null, 'label_023', 'Card details *') }}</label>
                            <div id="stripe-card-element"
                                 style="padding:12px;border:1px solid #ccc;border-radius:6px;background:#fff;"></div>
                            <div id="stripe-card-errors" role="alert"
                                 style="margin-top:6px;color:#c33;font-size:0.9em;min-height:1em;"></div>
                        </div>

                        <div id="magic-link-error" style="display:none;border:1px solid #c33;background:#fee;padding:12px;border-radius:6px;margin-bottom:12px;color:#c33;"></div>

                        <button type="submit" id="magic-link-submit"
                                data-booking-id="{{ $booking->id }}"
                                data-amount="{{ number_format($totalDue, 2, '.', '') }}"
                                data-stripe-url="{{ url('booking/payment/' . $booking->id) }}"
                                data-paypal-url="{{ url('booking/payment/paypal/' . $booking->id) }}"
                                data-authorize-url="{{ url('booking/payment/authorize/' . $booking->id) }}"
                                data-square-url="{{ url('booking/payment/square/' . $booking->id) }}"
                                style="width:100%;padding:14px;background:#1a73e8;color:#fff;border:none;border-radius:6px;font-size:1.05em;font-weight:bold;cursor:pointer;">
                            {{ Helper::label($cms ?? $data ?? null, 'label_024', 'Pay $') }}{{ number_format($totalDue, 2) }}
                        </button>
                    </form>
                @endif
            </div>

        </div><!-- /.magic-link-grid -->

    </div>
</section>

{{-- Disable browser caching so a Back / Forward returning here always
     re-runs payByMagicLink() on the server — that's where we check
     payment_status='paid' and bounce the guest forward to the confirmed
     page. Without this, a paid booking could re-render the payment form
     from bfcache. --}}
<meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate, max-age=0">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">

@if(in_array('stripe', $enabledGateways) && $stripePublishableKey)
<script src="https://js.stripe.com/v3/"></script>
@endif

<script>
(function () {
    var systemCopyData = {!! json_encode(app(\App\Services\SiteContent::class)->systemCopy($cms ?? $data ?? null), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
    function systemCopy(key) { return systemCopyData[key] == null ? '' : String(systemCopyData[key]); }
    function systemEscape(value) { return String(value).replace(/[&<>"']/g, function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }

/* ──────────────────────────────────────────────────────────────────
   Navigation guard — same shape as booking-confirmed / request-received,
   tuned for "mid-payment" semantics:
     • bfcache restore (Back/Forward) → hard reload so the controller
       re-checks payment_status. If already paid, server redirects to
       /booking-confirmed-instant; otherwise the form re-mounts cleanly.
     • popstate (Back hit on this same tab) → prompt; if guest confirms
       leave, send them home; otherwise push state back.
     • beforeunload → confirmation prompt once any field is touched, but not
       for our own successful payment/gateway redirects.
   ────────────────────────────────────────────────────────────────── */
(function () {

    var safeUrl = @json(url('/'));
    var anyTouched = false;
    var paying = false; // flips true the moment Pay is clicked, never resets
    var allowNavigation = false;

    // Push a state entry on top of this URL so a Back tap fires popstate
    // here instead of dropping the guest into the magic-link email.
    if (window.history.pushState) {
        window.history.pushState({ paying: true }, '', window.location.href);
    }

    window.addEventListener('popstate', function () {
        var msg = paying
            ? systemCopy("script_msg_001")
            : systemCopy("script_msg_002");
        if (confirm(msg)) {
            window.location.replace(safeUrl);
        } else {
            // Re-push so the next Back hit prompts again.
            if (window.history.pushState) {
                window.history.pushState({ paying: true }, '', window.location.href);
            }
        }
    });

    window.addEventListener('pageshow', function (event) {
        // bfcache restore — reload so the controller re-runs and the
        // payment_status='paid' redirect can fire. event.persisted is
        // true only on a back-forward-cache restore.
        if (event.persisted) {
            window.location.reload();
        }
    });

    window.addEventListener('beforeunload', function (e) {
        if (allowNavigation) return;
        if (!anyTouched && !paying) return; // don't nag if they haven't started
        var msg = paying
            ? systemCopy("script_msg_003")
            : systemCopy("script_msg_004");
        e.preventDefault();
        e.returnValue = msg;
        return msg;
    });

    // Mark "touched" once any user input lands.
    document.addEventListener('input', function () { anyTouched = true; }, true);
    document.addEventListener('change', function () { anyTouched = true; }, true);

    // Expose for the payment handler below to flip `paying` and read it.
    window.__caMagicLinkGuard = {
        markPaying:   function () { paying = true; },
        clearPaying:  function () { paying = false; },
        isPaying:     function () { return paying; },
        allowNavigation: function () {
            allowNavigation = true;
            paying = false;
            anyTouched = false;
        }
    };
})();

(function () {
    var form = document.getElementById('magic-link-form');
    if (!form) return;

    var btn       = document.getElementById('magic-link-submit');
    var errBox    = document.getElementById('magic-link-error');
    var cardArea  = document.getElementById('stripe-card-area');
    var cardErr   = document.getElementById('stripe-card-errors');
    var origLabel = btn ? btn.textContent : '';
    var inFlight  = false; // guard against double-clicks during async work
    var guard     = window.__caMagicLinkGuard;

    // CSRF token from form for fetch posts.
    var csrfInput = form.querySelector('input[name="_token"]');
    var csrfToken = csrfInput ? csrfInput.value : '';

    // Stripe Elements setup (v3, card field).
    var stripe = null;
    var card   = null;
    var stripePk = @json($stripePublishableKey ?? '');

    if (window.Stripe && stripePk) {
        stripe = window.Stripe(stripePk);
        var elements = stripe.elements();
        card = elements.create('card', {
            style: {
                base: {
                    fontSize: '15px',
                    color: '#222',
                    '::placeholder': { color: '#999' }
                },
                invalid: { color: '#c33' }
            }
        });
        card.mount('#stripe-card-element');
        card.on('change', function (event) {
            cardErr.textContent = (event.error && event.error.message) || '';
        });
    }

    // Show/hide card field as method radios change.
    function syncCardVisibility() {
        var checked = form.querySelector('input[name="payment_method"]:checked')
                   || form.querySelector('input[name="payment_method"]');
        var method = checked ? checked.value : null;
        if (cardArea) {
            cardArea.style.display = (method === 'stripe') ? '' : 'none';
        }
    }
    Array.prototype.forEach.call(
        form.querySelectorAll('input[name="payment_method"]'),
        function (el) { el.addEventListener('change', syncCardVisibility); }
    );
    syncCardVisibility();

    function showError(msg) {
        errBox.textContent = msg;
        errBox.style.display = 'block';
    }
    function clearError() {
        errBox.textContent = '';
        errBox.style.display = 'none';
    }

    function lockBtn(label) {
        inFlight = true;
        if (guard) guard.markPaying();
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
        btn.style.opacity = '0.7';
        btn.style.cursor = 'not-allowed';
        btn.textContent = label || systemCopy('payment_processing_label');
    }
    function unlockBtn() {
        inFlight = false;
        if (guard) guard.clearPaying();
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
        btn.style.opacity = '';
        btn.style.cursor = '';
        btn.textContent = origLabel;
    }

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        // Double-click guard. The button.disabled flip below is the primary
        // protection, but a second click that lands in the same event-loop
        // tick (before the browser repaints disabled) would still fire — the
        // inFlight flag short-circuits that race.
        if (inFlight) return;
        if (!form.checkValidity()) { form.reportValidity(); return; }

        clearError();
        var checked = form.querySelector('input[name="payment_method"]:checked')
                   || form.querySelector('input[name="payment_method"]');
        var method  = checked ? checked.value : null;

        if (!method) {
            showError(systemCopy("script_msg_005"));
            return;
        }

        if (method === 'stripe') {
            if (!stripe || !card) {
                showError(systemCopy("script_msg_006"));
                return;
            }
            lockBtn(systemCopy('payment_processing_label'));

            stripe.createToken(card).then(function (result) {
                if (result.error) {
                    cardErr.textContent = result.error.message || systemCopy("script_msg_007");
                    unlockBtn();
                    return;
                }
                var fd = new FormData();
                fd.append('_token', csrfToken);
                fd.append('stripeToken', result.token.id);
                fd.append('amount', btn.getAttribute('data-amount'));

                fetch(btn.getAttribute('data-stripe-url'), {
                    method: 'POST',
                    body: fd,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', "Accept": 'application/json' },
                    credentials: 'same-origin'
                })
                .then(function (resp) { return resp.json().then(function (data) { return { ok: resp.ok, data: data }; }); })
                .then(function (res) {
                    if (res.data && res.data.success && res.data.redirect_url) {
                        // Successful charge — this redirect is intentional, so do
                        // not let the beforeunload guard show a scary browser prompt.
                        if (guard && guard.allowNavigation) guard.allowNavigation();
                        window.location.href = res.data.redirect_url;
                        return;
                    }
                    var msg = (res.data && (res.data.error_message || res.data.message)) || systemCopy("script_msg_009");
                    showError(msg);
                    unlockBtn();
                })
                .catch(function () {
                    showError(systemCopy("script_msg_010"));
                    unlockBtn();
                });
            }).catch(function () {
                showError(systemCopy("script_msg_011"));
                unlockBtn();
            });
            return;
        }

        // Other gateways (paypal/authorize/square): redirect to gateway's own form page.
        // Stripe-only is the v1 supported flow; the others render placeholder/legacy pages.
        var url = null;
        switch (method) {
            case 'paypal':    url = btn.getAttribute('data-paypal-url'); break;
            case 'authorize': url = btn.getAttribute('data-authorize-url'); break;
            case 'square':    url = btn.getAttribute('data-square-url'); break;
        }
        if (!url) {
            showError(systemCopy("script_msg_012"));
            return;
        }
        // Lock the button before navigating so a second click before the new
        // page loads doesn't fire a duplicate request.
        lockBtn(systemCopy('payment_redirecting_label'));
        if (guard && guard.allowNavigation) guard.allowNavigation();
        window.location.href = url;
    });
})();
})();
</script>

@endsection
