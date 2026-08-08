<x-filament-panels::page>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="text-xs uppercase border-b border-gray-200 dark:border-gray-700">
                <tr>
                    <th scope="col" class="px-3 py-2">{{ __('payments-core::messages.overview.column.id') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('payments-core::messages.overview.column.name') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('payments-core::messages.overview.column.source') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('payments-core::messages.overview.column.active') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('payments-core::messages.overview.column.frontend') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('payments-core::messages.overview.column.pos') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('payments-core::messages.overview.column.online') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('payments-core::messages.overview.column.currencies') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('payments-core::messages.overview.column.refundable') }}</th>
                    <th scope="col" class="px-3 py-2">{{ __('payments-core::messages.overview.column.class') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($this->getMethods() as $method)
                    <tr class="border-b border-gray-100 dark:border-gray-800">
                        <td class="px-3 py-2 font-mono">{{ $method['id'] }}</td>
                        <td class="px-3 py-2 font-medium">{{ $method['name'] }}</td>
                        <td class="px-3 py-2">{{ $method['source'] }}</td>
                        <td class="px-3 py-2">{{ $method['active'] ? '✓' : '—' }}</td>
                        <td class="px-3 py-2">{{ $method['show_on_frontend'] ? '✓' : '—' }}</td>
                        <td class="px-3 py-2">{{ $method['pos'] ? '✓' : '—' }}</td>
                        <td class="px-3 py-2">{{ $method['online'] ? '✓' : '—' }}</td>
                        <td class="px-3 py-2">{{ $method['currencies'] }}</td>
                        <td class="px-3 py-2">{{ $method['refundable'] ? '✓' : '—' }}</td>
                        <td class="px-3 py-2 font-mono text-xs opacity-70">{{ $method['class'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
