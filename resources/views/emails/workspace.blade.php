<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;color:#18181b">
<h2>{{ $heading }}</h2><p>{{ $bodyText }}</p>
@if($actionUrl)<p><a href="{{ $actionUrl }}">{{ $actionLabel ?? 'Open TeamDesk' }}</a></p>@endif
<p style="color:#71717a">TeamDesk</p></body></html>
