{{--
    One currency's plan-wise sales. $code: currency; $data: SalesReport::sales()[$code]; $limit: rows to show (null = all);
    $periodLabel: caption text. Amounts are the taxable value (before GST); currencies are never mixed.
--}}
@php
    $rows = $limit ? array_slice($data['rows'], 0, $limit) : $data['rows'];
    $t = $data['totals'];
@endphp
<div class="overflow-x-auto">
    <table class="data-table min-w-[40rem]">
        <caption class="sr-only">Sales in {{ $code }}, {{ $periodLabel }}{{ $limit ? ', top '.$limit : '' }}</caption>
        <thead>
            <tr>
                <th scope="col">Plan or domain</th>
                <th scope="col" class="text-right">Sold</th>
                <th scope="col" class="text-right">New revenue</th>
                <th scope="col" class="text-right">Renewals</th>
                <th scope="col" class="text-right">Renewal revenue</th>
                <th scope="col" class="text-right">Upgrades</th>
                <th scope="col" class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <th scope="row" class="font-normal">
                        <span class="block font-semibold text-ink">{{ $row['label'] }}</span>
                        <span class="block text-xs">{{ $row['group'] }}</span>
                    </th>
                    <td class="text-right tabular-nums">{{ number_format($row['new_units']) }}</td>
                    <td class="text-right"><x-money :amount="$row['new_revenue']" :currency="$code" /></td>
                    <td class="text-right tabular-nums">{{ number_format($row['renewals']) }}</td>
                    <td class="text-right"><x-money :amount="$row['renewal_revenue']" :currency="$code" /></td>
                    <td class="text-right"><span class="tabular-nums">{{ number_format($row['upgrades']) }}</span>@if ($row['upgrades']) <span class="block text-xs"><x-money :amount="$row['upgrade_revenue']" :currency="$code" /></span>@endif</td>
                    <td class="text-right font-semibold text-ink"><x-money :amount="$row['total']" :currency="$code" /></td>
                </tr>
            @empty
                <tr><td colspan="7">No paid sales in {{ $code }} for this period.</td></tr>
            @endforelse
        </tbody>
        @if ($data['rows'])
            <tfoot class="border-t-2 border-line-strong text-sm">
                @if ($t['discounts'] != 0)
                    <tr>
                        <th scope="row" class="px-4 py-2 text-left font-normal" colspan="6">Promo code discounts</th>
                        <td class="px-4 py-2 text-right"><x-money :amount="$t['discounts']" :currency="$code" /></td>
                    </tr>
                @endif
                <tr class="font-semibold text-ink">
                    <th scope="row" class="px-4 py-3 text-left">All plans and domains{{ $limit && count($data['rows']) > $limit ? ' ('.count($data['rows']).')' : '' }}</th>
                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($t['new_units']) }}</td>
                    <td class="px-4 py-3 text-right"><x-money :amount="$t['new_revenue']" :currency="$code" /></td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($t['renewals']) }}</td>
                    <td class="px-4 py-3 text-right"><x-money :amount="$t['renewal_revenue']" :currency="$code" /></td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ number_format($t['upgrades']) }}</td>
                    <td class="px-4 py-3 text-right"><x-money :amount="$t['total']" :currency="$code" /></td>
                </tr>
            </tfoot>
        @endif
    </table>
</div>
