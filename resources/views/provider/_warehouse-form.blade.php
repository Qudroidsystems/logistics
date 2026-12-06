<form method="POST" action="{{ $w ? route('provider.warehouse.update', $w->id) : route('provider.warehouse.store') }}" class="row g-2 mt-1 wh-form">@csrf
    <div class="col-8"><input name="name" class="form-control form-control-sm" placeholder="Name, e.g. East depot" required maxlength="120" value="{{ $w->name ?? '' }}"></div>
    <div class="col-4"><input name="code" class="form-control form-control-sm" placeholder="Code" required maxlength="16" value="{{ $w->code ?? '' }}"></div>
    <div class="col-12 position-relative"><input name="line1" class="form-control form-control-sm" placeholder="Address" required autocomplete="off" value="{{ $w->line1 ?? '' }}">
        <div class="wh-sug list-group position-absolute w-100" style="z-index: 20; display: none"></div></div>
    <input type="hidden" name="lat" value="{{ $w->lat ?? '' }}"><input type="hidden" name="lng" value="{{ $w->lng ?? '' }}">
    <div class="col-6"><input name="contact_name" class="form-control form-control-sm" placeholder="Contact" maxlength="120" value="{{ $w->contact_name ?? '' }}"></div>
    <div class="col-6"><input name="contact_phone" class="form-control form-control-sm" placeholder="Phone" maxlength="24" value="{{ $w->contact_phone ?? '' }}"></div>
    <div class="col-12"><input name="hours" class="form-control form-control-sm" placeholder="Opening hours" maxlength="120" value="{{ $w->hours ?? '' }}"></div>
    @if($w)<div class="col-12 form-check ms-2"><input type="hidden" name="active" value="0"><input class="form-check-input" type="checkbox" name="active" value="1" id="wa{{ $w->id }}" @checked($w->active)><label class="form-check-label small" for="wa{{ $w->id }}">Open</label></div>@endif
    <div class="col-12"><button class="btn btn-sm btn-outline-primary">{{ $w ? 'Save' : 'Add warehouse' }}</button></div>
</form>
