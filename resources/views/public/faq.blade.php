@extends('public._layout', ['title' => __('Questions and answers').' · '.$brand['name'], 'description' => __('Answers about prices, booking, drop-off stores, payment and tracking.')])
@section('content')
<div class="container py-5" style="max-width: 820px">
    <h1 class="h3 fw-bold mb-1">{{ __('Questions and answers') }}</h1>
    <p class="text-muted mb-3">{{ __('Can\'t find it?') }} <a href="{{ route('help.assistant') }}">{{ __('Ask our help assistant') }}</a>@if(config('booking.contact_email')), {{ __('or email') }} <a href="mailto:{{ config('booking.contact_email') }}">{{ config('booking.contact_email') }}</a>@endif.</p>
    <input type="search" id="faqSearch" class="form-control mb-4" placeholder="{{ __('Search the answers') }}" aria-label="{{ __('Search the answers') }}">
    @forelse($groups as $cat => $items)
        <section class="mb-4 faq-group">
            <h2 class="h5 fw-bold">{{ __($cat) }}</h2>
            @foreach($items as $f)
                <details class="pub-card mb-2 faq-item"><summary class="fw-semibold">{{ $f->question }}</summary><div class="mt-2" style="white-space: pre-line">{{ $f->answer }}</div></details>
            @endforeach
        </section>
    @empty
        <p class="text-muted">{{ __('No questions yet.') }}</p>
    @endforelse
</div>
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $groups->flatten(1)->map(fn ($f) => ['@type' => 'Question', 'name' => $f->question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f->answer]])->values()], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
<script>
document.getElementById('faqSearch').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase();
    document.querySelectorAll('.faq-item').forEach(function (d) { var hit = !q || d.textContent.toLowerCase().indexOf(q) >= 0; d.style.display = hit ? '' : 'none'; if (q && hit) d.open = true; });
    document.querySelectorAll('.faq-group').forEach(function (g) { g.style.display = g.querySelector('.faq-item:not([style*="none"])') ? '' : 'none'; });
});
</script>
@endsection
