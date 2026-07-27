@props(['text'])

{!! app(\App\Support\HelpdeskTextRenderer::class)->render($text) !!}
