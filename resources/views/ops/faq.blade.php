@extends('layouts.master')

@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="FAQ" icon="ri-question-answer-line" subtitle="The public questions and answers page, also used by the help assistant. Lower position numbers show first." :back="route('ops.dashboard')" back-label="Operations">
        <x-slot:pills><a class="cb-meta-pill" href="{{ route('faq') }}" target="_blank">Open the public page</a></x-slot:pills>
    </x-cb.hero>
    @include('ops._flash')
    <x-cb.card title="Add a question" icon="ri-add-line" class="mb-3">
        <form method="POST" action="{{ route('ops.faq.store') }}" class="row g-2">@csrf
            <div class="col-md-3"><input name="category" class="form-control" placeholder="Category, e.g. Payment" required maxlength="60"></div>
            @if(count($languages) > 1)<div class="col-md-2"><select name="locale" class="form-select" aria-label="Language">@foreach($languages as $l)<option value="{{ $l }}">{{ \App\Support\Locale::NAMES[$l] ?? $l }}</option>@endforeach</select></div>@endif
            <div class="col-md-{{ count($languages) > 1 ? 5 : 7 }}"><input name="question" class="form-control" placeholder="Question" required maxlength="200"></div>
            <div class="col-md-2"><input name="position" type="number" class="form-control" placeholder="Position" value="{{ ($rows->max('position') ?? 0) + 10 }}"></div>
            <div class="col-12"><textarea name="answer" class="form-control" rows="2" placeholder="Answer" required maxlength="3000"></textarea></div>
            <div class="col-12 d-flex justify-content-between"><div class="form-check"><input type="hidden" name="published" value="0"><input class="form-check-input" type="checkbox" name="published" value="1" id="pubNew" checked><label class="form-check-label" for="pubNew">Published</label></div><button class="btn btn-primary">Add</button></div>
        </form>
    </x-cb.card>
    @foreach($rows as $f)
        <x-cb.card :title="$f->question" icon="ri-question-line" class="mb-2">
            <form method="POST" action="{{ route('ops.faq.update', $f->id) }}" class="row g-2">@csrf
                <div class="col-md-3"><input name="category" class="form-control form-control-sm" value="{{ $f->category }}" required maxlength="60"></div>
                @if(count($languages) > 1)<div class="col-md-2"><select name="locale" class="form-select form-select-sm" aria-label="Language">@foreach($languages as $l)<option value="{{ $l }}" @selected(($f->locale ?? 'en') === $l)>{{ \App\Support\Locale::NAMES[$l] ?? $l }}</option>@endforeach</select></div>@endif
                <div class="col-md-{{ count($languages) > 1 ? 5 : 7 }}"><input name="question" class="form-control form-control-sm" value="{{ $f->question }}" required maxlength="200"></div>
                <div class="col-md-2"><input name="position" type="number" class="form-control form-control-sm" value="{{ $f->position }}"></div>
                <div class="col-12"><textarea name="answer" class="form-control form-control-sm" rows="2" required maxlength="3000">{{ $f->answer }}</textarea></div>
                <div class="col-12 d-flex justify-content-between align-items-center">
                    <div class="form-check"><input type="hidden" name="published" value="0"><input class="form-check-input" type="checkbox" name="published" value="1" id="pub{{ $f->id }}" @checked($f->published)><label class="form-check-label small" for="pub{{ $f->id }}">Published</label></div>
                    <div class="d-flex gap-2"><button class="btn btn-sm btn-primary">Save</button>
                        <button class="btn btn-sm btn-outline-danger" form="del{{ $f->id }}" onclick="return confirm('Remove this question?')">Remove</button></div>
                </div>
            </form>
            <form method="POST" action="{{ route('ops.faq.destroy', $f->id) }}" id="del{{ $f->id }}">@csrf</form>
        </x-cb.card>
    @endforeach
</div></div></div>
@endsection
