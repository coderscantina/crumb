@php($brand = app(\App\Support\MailBrand::class)->current())
<x-mail::layout>
{{-- Header: the team's or the install's brand, set per notification by App\Listeners\BrandNotification. --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
@if ($brand->logoUrl)
<img src="{{ $brand->logoUrl }}" alt="{{ $brand->name }}" style="max-height: 48px; max-width: 240px;">
@else
{{ $brand->name }}
@endif
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ $brand->name }}. {{ __('All rights reserved.') }}
@if ($brand->supportEmail || $brand->supportUrl)
<br>{{ __('branding.mail_support') }} <a href="{{ $brand->supportEmail ? 'mailto:'.$brand->supportEmail : $brand->supportUrl }}">{{ $brand->supportEmail ?? $brand->supportUrl }}</a>
@endif
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
