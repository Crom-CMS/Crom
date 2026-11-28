<div class="grid grid-cols-12 gap-x-4 gap-y-6">
    @foreach ($fields as $field)
        @include('crom::cp.partials.field', ['field' => $field, 'sidebar' => $sidebar])
    @endforeach
</div>
