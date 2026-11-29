@php($brand = app(\App\Support\MailBrand::class)->current())
<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ $brand->name }}
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
            © {{ date('Y') }} {{ $brand->name }}. @lang('All rights reserved.')
@if ($brand->supportEmail || $brand->supportUrl)
            {{ __('branding.mail_support') }} {{ $brand->supportEmail ?? $brand->supportUrl }}
@endif
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
