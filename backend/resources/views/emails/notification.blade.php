<x-mail::message>
# {{ $title }}

{{ $body }}

@if ($actionUrl)
<x-mail::button :url="$actionUrl">
{{ $actionLabel }}
</x-mail::button>
@endif

You are receiving this because you have an account on {{ config('app.name') }}.
</x-mail::message>