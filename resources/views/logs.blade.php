<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Logs del sistema</h2></x-slot>
    <div class="max-w-7xl mx-auto py-8 px-4 space-y-6">
        <section class="bg-white shadow-sm rounded-lg p-6 space-y-4">
            <x-input-error :messages="$errors->all()" />
            <form action="{{ route('logs.index') }}" class="flex flex-wrap gap-4 items-end">
                @foreach (['module' => ['Módulo', $modules], 'level' => ['Nivel', $levels]] as $key => [$label, $options])
                    <label class="text-sm">{{ $label }}
                        <select class="block mt-1 rounded-md border-gray-300 text-sm" name="{{ $key }}">
                            <option value="">Todos</option>
                            @foreach ($options as $option)
                                <option @selected(request($key) === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <label class="text-sm">Fecha<x-text-input class="block mt-1 text-sm" type="date" name="date" :value="request('date')" /></label>
                <label class="text-sm">HTTP<x-text-input class="block mt-1 w-20 text-sm" name="status" maxlength="3" placeholder="429" :value="request('status')" /></label>
                <label class="text-sm">Mensaje o ID<x-text-input class="block mt-1 text-sm" name="q" maxlength="150" :value="request('q')" /></label>
                <label class="text-sm"><input type="checkbox" name="include" value="1" @checked(request()->boolean('include') || in_array(request()->integer('status'), [404,429]))> Incluir 404 y 429 de Hapag y MSC</label>
                <x-primary-button>Filtrar</x-primary-button>
                <a href="{{ route('logs.index') }}" class="underline text-sm">Limpiar</a>
            </form>
        </section>
        <section class="bg-white shadow-sm rounded-lg divide-y">
            @forelse ($rows as $row)
                <article class="p-4 text-sm">
                    <div class="flex flex-wrap gap-4 text-gray-600">
                        <time>{{ $row->created_at }}</time>
                        <strong>{{ $row->module }}</strong>
                        <strong @class(['text-red-600' => in_array($row->level, ['ERROR','CRITICAL','ALERT','EMERGENCY'])])>{{ $row->level }}</strong>
                        @if ($row->http_status) HTTP {{ $row->http_status }} @endif
                    </div>
                    <p class="mt-1 font-mono break-all">{{ $row->message }}</p>
                    @if ($row->context || $row->exception)
                        <details class="mt-2">
                            <summary class="cursor-pointer">Detalles</summary>
                            <pre class="overflow-auto text-xs mt-2">{{ $row->exception }}
{{ $row->context ? json_encode(json_decode($row->context), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '' }}
{{ $row->trace }}</pre>
                        </details>
                    @endif
                </article>
            @empty
                <p class="p-6">Sin registros para estos filtros.</p>
            @endforelse
        </section>
        {{ $rows->links() }}
    </div>
</x-app-layout>
