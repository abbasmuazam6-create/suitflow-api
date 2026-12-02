@php $messages = $errors->getBag($bag ?? 'default')->all(); @endphp
@if ($messages !== [])
    <div class="flash flash--error" role="alert">
        <p>Fix these and try again:</p>
        <ul>
            @foreach ($messages as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
