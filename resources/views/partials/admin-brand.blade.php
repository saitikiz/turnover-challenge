@php
    $name = trans('panel.site_title');
    $logo = \App\Support\BrandLogo::url();
@endphp
<span class="admin-brand">
    @if ($logo)
        <img src="{{ $logo }}" alt="{{ config('app.name') }}">
    @endif
    @if (! $logo || $name !== config('app.name'))
        <strong>{{ $name }}</strong>
    @endif
    @if (config('branding.admin_slogan'))
        <small>{{ config('branding.admin_slogan') }}</small>
    @endif
</span>
