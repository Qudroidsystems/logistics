@extends('public._layout', ['title' => __('Help assistant').' · '.$brand['name'], 'noindex' => true])
@section('content')
<div class="container py-5" style="max-width: 720px">
    <h1 class="h3 fw-bold mb-1">{{ __('Help assistant') }}</h1>
    <p class="text-muted small mb-3">{{ __('Ask about prices, booking, drop-off stores, payment or your order.') }} {!! __('It answers from our :faq and can pass you to a person.', ['faq' => '<a href="'.e(route('faq')).'">'.e(__('questions and answers')).'</a>'.(auth()->check() ? e(__(' and your recent orders')) : '')]) !!}</p>
    <div class="pub-card" style="min-height: 320px">
        <div id="chat" class="d-flex flex-column gap-2 mb-3" aria-live="polite">
            <div class="ha-msg ha-bot">{{ __('Hi! What can I help you with?') }}</div>
        </div>
        <form id="askForm" class="d-flex gap-2">
            <input id="askInput" class="form-control" maxlength="500" placeholder="{{ __('Type your question') }}" autocomplete="off" required aria-label="{{ __('Your question') }}">
            <button class="btn btn-primary" id="askBtn">{{ __('Send') }}</button>
        </form>
        <div id="handoff" class="mt-3 d-none">
            @auth
                <button type="button" id="personBtn" class="btn btn-outline-primary btn-sm">{{ __('Talk to a person') }}</button>
            @else
                <div class="small">{{ __('Talk to a person') }}:
                    @if(config('booking.whatsapp'))<a href="https://wa.me/{{ preg_replace('/\D/', '', config('booking.whatsapp')) }}">WhatsApp</a> · @endif
                    @if(config('booking.contact_phone'))<a href="tel:{{ preg_replace('/[^\d+]/', '', config('booking.contact_phone')) }}">{{ config('booking.contact_phone') }}</a> · @endif
                    @if(config('booking.contact_email'))<a href="mailto:{{ config('booking.contact_email') }}">{{ config('booking.contact_email') }}</a> · @endif
                    {{ __('or') }} <a href="{{ route('login') }}">{{ __('sign in') }}</a> {{ __('to send us a message.') }}</div>
            @endauth
        </div>
    </div>
</div>
<style>
    .ha-msg { max-width: 85%; padding: 8px 12px; border-radius: 12px; white-space: pre-line; }
    .ha-bot { background: #f1f5f9; align-self: flex-start; }
    .ha-me { background: #0f766e; color: #fff; align-self: flex-end; }
    .ha-faq { font-size: 13px; align-self: flex-start; }
</style>
<script>
(function () {
    var history = [], chat = document.getElementById('chat'), input = document.getElementById('askInput'), btn = document.getElementById('askBtn');
    var CSRF = @json(csrf_token());
    function add(text, who) { var d = document.createElement('div'); d.className = 'ha-msg ' + (who === 'user' ? 'ha-me' : 'ha-bot'); d.textContent = text; chat.appendChild(d); d.scrollIntoView({block: 'nearest'}); return d; }
    function post(url, body) { return fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF}, body: JSON.stringify(body)}).then(function (r) { return r.json().then(function (j) { j._status = r.status; return j; }); }); }
    document.getElementById('askForm').addEventListener('submit', function (e) {
        e.preventDefault();
        var q = input.value.trim(); if (!q) return;
        add(q, 'user'); input.value = ''; btn.disabled = true;
        var wait = add('…', 'assistant');
        post(@json(route('help.assistant.ask')), {question: q, history: history}).then(function (j) {
            wait.remove();
            if (j._status !== 200) { add(j.message || {{ \Illuminate\Support\Js::from(__('Something went wrong. Try again.')) }}, 'assistant'); return; }
            add(j.answer, 'assistant');
            history.push({role: 'user', text: q}, {role: 'assistant', text: j.answer});
            (j.faq || []).forEach(function (f) { var a = document.createElement('div'); a.className = 'ha-faq'; a.innerHTML = {{ \Illuminate\Support\Js::from(__('Related:')) }} + ' <a href="{{ route('faq') }}">' + f.question.replace(/[&<>]/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;'}[c]; }) + '</a>'; chat.appendChild(a); });
            if (j.handoff) document.getElementById('handoff').classList.remove('d-none');
        }).catch(function () { wait.remove(); add({{ \Illuminate\Support\Js::from(__('We could not reach the assistant. Check your connection.')) }}, 'assistant'); })
          .finally(function () { btn.disabled = false; input.focus(); });
    });
    var person = document.getElementById('personBtn');
    if (person) person.addEventListener('click', function () {
        person.disabled = true;
        post(@json(route('help.assistant.person')), {history: history.length ? history : [{role: 'user', text: {{ \Illuminate\Support\Js::from(__('I would like to talk to a person.')) }}}]}).then(function (j) {
            if (j.url) { add({{ \Illuminate\Support\Js::from(__('Done: we opened a help request and will reply there.')) }}, 'assistant'); window.location = j.url; }
            else { add(j.message || {{ \Illuminate\Support\Js::from(__('Could not open a help request.')) }}, 'assistant'); person.disabled = false; }
        });
    });
})();
</script>
@endsection
