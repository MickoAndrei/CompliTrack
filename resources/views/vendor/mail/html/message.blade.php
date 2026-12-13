<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
CompliTrack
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
CompliTrack — USTP Quality Assurance<br>
© {{ date('Y') }} CompliTrack. {{ __('All rights reserved.') }}<br>
This is an automated message. Please do not reply.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
