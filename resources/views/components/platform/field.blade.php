@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'bag' => 'default',
])
@php
    $key = str_replace(['[', ']'], ['.', ''], $name);
    $inputId = 'f-'.str_replace('.', '-', $key);
    $message = $errors->getBag($bag)->first($key);
@endphp
<div @class(['field', 'field--error' => $message !== ''])>
    <label for="{{ $inputId }}">{{ $label }}</label>
    <input id="{{ $inputId }}" name="{{ $name }}" type="{{ $type }}"
        @if ($type !== 'password') value="{{ old($key, $value) }}" @endif
        @if ($message !== '') aria-invalid="true" aria-describedby="{{ $inputId }}-error" @elseif ($hint) aria-describedby="{{ $inputId }}-hint" @endif
        {{ $attributes }}>
    @if ($message !== '')
        <p class="field__error" id="{{ $inputId }}-error">{{ $message }}</p>
    @elseif ($hint)
        <p class="field__hint" id="{{ $inputId }}-hint">{{ $hint }}</p>
    @endif
</div>
