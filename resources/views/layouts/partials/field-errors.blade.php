@if ($messages)
    <ul class="mt-2 text-sm text-red-600 space-y-1" role="alert">
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
