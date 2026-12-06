{{-- WHM "List accounts" preview for the reseller page (dark). Example agency and client data, labelled. --}}
@php
    $accounts = [
        ['sharmasweets.in', 'Agency Basic', 18, 'active'],
        ['pixelcraft.studio', 'Agency Pro', 42, 'active'],
        ['drmehtaclinic.com', 'Agency Basic', 9, 'active'],
        ['kaveriexports.co.in', 'Agency Pro', 64, 'active'],
        ['oldclient.net', 'Agency Basic', 3, 'suspended'],
    ];
@endphp
<figure {{ $attributes->class('relative') }} aria-label="Example: a reseller's WHM account list">
    <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-dark bg-navy/80 p-2 shadow-2xl shadow-black/50 backdrop-blur">
        <div class="overflow-hidden rounded-[var(--radius-panel)] border border-line-dark bg-midnight">
            <div class="flex items-center gap-3 border-b border-line-dark px-4 py-3">
                <span class="grid size-8 place-items-center rounded-lg bg-cobalt text-paper"><x-lucide name="layout-dashboard" class="size-4" /></span>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-paper">YourAgency Hosting</p>
                    <p class="truncate text-xs">WHM · ns1.youragency.in · ns2.youragency.in</p>
                </div>
                <span class="hidden rounded-md bg-cobalt px-3 py-1.5 text-xs font-semibold text-paper sm:inline-flex sm:items-center sm:gap-1.5"><x-lucide name="plus" class="size-3.5" />Create account</span>
            </div>
            <div class="grid grid-cols-3 gap-px border-b border-line-dark bg-line-dark text-center">
                @foreach ([['Accounts', '23 of 50'], ['Disk used', '61 of 200 GB'], ['Packages', '2']] as [$k, $v])
                    <div class="bg-midnight px-2 py-3"><p class="text-[11px]">{{ $k }}</p><p class="font-display font-semibold text-paper">{{ $v }}</p></div>
                @endforeach
            </div>
            <table class="w-full text-left text-sm">
                <caption class="sr-only">Example client accounts</caption>
                <thead class="text-xs"><tr><th class="px-4 py-2 font-medium" scope="col">Domain</th><th class="hidden px-2 py-2 font-medium sm:table-cell" scope="col">Package</th><th class="px-2 py-2 font-medium" scope="col">Disk</th><th class="px-4 py-2 text-right font-medium" scope="col">Status</th></tr></thead>
                <tbody class="divide-y divide-line-dark">
                    @foreach ($accounts as [$domain, $pkg, $disk, $status])
                        <tr>
                            <td class="max-w-[8rem] truncate sm:max-w-[9rem] px-4 py-2.5 font-medium text-paper">{{ $domain }}</td>
                            <td class="hidden px-2 py-2.5 sm:table-cell">{{ $pkg }}</td>
                            <td class="px-2 py-2.5"><span class="flex items-center gap-2"><span class="hidden h-1.5 w-14 rounded-full bg-paper/10 sm:block"><span class="block h-1.5 rounded-full bg-cobalt-bright" style="width: {{ $disk }}%"></span></span><span class="price text-xs">{{ $disk }}%</span></span></td>
                            <td class="px-4 py-2.5 text-right">
                                @if ($status === 'active')
                                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-bright"><span class="size-1.5 rounded-full bg-emerald-bright"></span>Active</span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-mute"><x-lucide name="pause" class="size-3" />Suspended</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="border-t border-line-dark px-4 py-2.5 text-[11px]">Example agency. Your clients see only your brand.</p>
        </div>
    </div>
</figure>
