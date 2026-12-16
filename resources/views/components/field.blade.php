@props(['name', 'label', 'type' => 'text', 'hint' => null, 'value' => null, 'autocomplete' => null, 'bag' => 'default'])
@php
    $error = $errors->getBag($bag)->first($name);
    $describedBy = trim(($hint ? $name.'-hint ' : '').($error ? $name.'-error' : ''));
@endphp
<div class="field">
<label for="{{ $name }}">{{ $label }}</label>
<input type="{{ $type }}" name="{{ $name }}" id="{{ $name }}"@if ($type !== 'password') value="{{ $value }}"@endif @if ($autocomplete) autocomplete="{{ $autocomplete }}"@endif @if ($describedBy) aria-describedby="{{ $describedBy }}"@endif @if ($error) aria-invalid="true" @errorFocus @endif {{ $attributes }}>
@if ($hint)<span class="field-hint" id="{{ $name }}-hint">{{ $hint }}</span>@endif
@if ($error)<span class="field-error" id="{{ $name }}-error">{{ $error }}</span>@endif
</div>
