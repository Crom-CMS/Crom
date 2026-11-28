<section class="mx-auto max-w-xl px-6 py-12">
    @if (!empty($heading))
        <h2 class="mb-6 text-2xl font-bold tracking-tight text-zinc-900">{{ $heading }}</h2>
    @endif
    @if (!empty($handle) && ($form = crom_form($handle)))
        {!! $form->render() !!}
    @endif
</section>
