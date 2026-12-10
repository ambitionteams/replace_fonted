{{--
    One currency's plan-wise sales. $code: currency; $data: SalesReport::sales()[$code]; $limit: rows to show (null = all);
    $periodLabel: caption text. Amounts are the taxable value (before GST); currencies are never mixed.
--}}
@php
    $rows = $limit ? array_slice($data['rows'], 0, $limit) : $data['rows'];
    $t = $data['totals'];
@endphp
<x-ui.table :flush="$flush ?? false" :label="'Sales in '.$code.', '.$periodLabel.($limit ? ', top '.$limit : '')" :empty="! $rows" :empty-title="'No paid sales in '.$code.' for this period'" empty-icon="chart-column" class="min-w-0">
    <x-slot:head>
        <th scope="col">Plan or domain</th>
        <th scope="col" class="num">Sold</th>
        <th scope="col" class="num">New revenue</th>
        <th scope="col" class="num">Renewals</th>
        <th scope="col" class="num">Renewal revenue</th>
        <th scope="col" class="num">Upgrades</th>
        <th scope="col" class="num">Total</th>
    </x-slot:head>
    @foreach ($rows as $row)
        <tr>
            <th scope="row" class="bg-transparent px-4 py-3 text-sm font-normal text-ink-soft">
                <span class="block font-semibold text-ink">{{ $row['label'] }}</span>
                <span class="block text-xs">{{ $row['group'] }}</span>
            </th>
            <td class="num">{{ number_format($row['new_units']) }}</td>
            <td class="num"><x-money :amount="$row['new_revenue']" :currency="$code" /></td>
            <td class="num">{{ number_format($row['renewals']) }}</td>
            <td class="num"><x-money :amount="$row['renewal_revenue']" :currency="$code" /></td>
            <td class="num">{{ number_format($row['upgrades']) }}@if ($row['upgrades']) <span class="block text-xs"><x-money :amount="$row['upgrade_revenue']" :currency="$code" /></span>@endif</td>
            <td class="num font-semibold text-ink"><x-money :amount="$row['total']" :currency="$code" /></td>
        </tr>
    @endforeach
    @if ($data['rows'])
        <x-slot:foot>
            @if ($t['discounts'] != 0)
                <tr>
                    <th scope="row" class="bg-transparent px-4 py-2 text-left text-sm font-normal text-ink-soft" colspan="6">Promo code discounts</th>
                    <td class="num px-4 py-2"><x-money :amount="$t['discounts']" :currency="$code" /></td>
                </tr>
            @endif
            <tr>
                <th scope="row" class="bg-transparent px-4 py-3 text-left text-sm text-ink">All plans and domains{{ $limit && count($data['rows']) > $limit ? ' ('.count($data['rows']).')' : '' }}</th>
                <td class="num">{{ number_format($t['new_units']) }}</td>
                <td class="num"><x-money :amount="$t['new_revenue']" :currency="$code" /></td>
                <td class="num">{{ number_format($t['renewals']) }}</td>
                <td class="num"><x-money :amount="$t['renewal_revenue']" :currency="$code" /></td>
                <td class="num">{{ number_format($t['upgrades']) }}</td>
                <td class="num"><x-money :amount="$t['total']" :currency="$code" /></td>
            </tr>
        </x-slot:foot>
    @endif
</x-ui.table>
