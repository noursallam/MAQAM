{{--
    Inline validation message under a field. Pair with @error('field') aria-invalid="true" @enderror on the input.
    @include('admin.components.field-error', ['field' => 'name_ar'])
--}}
@error($field)
    <p class="mt-1 text-xs font-medium text-red-600" role="alert">{{ $message }}</p>
@enderror
