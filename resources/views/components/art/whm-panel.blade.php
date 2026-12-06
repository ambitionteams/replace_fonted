{{-- WHM "List accounts" preview for the reseller page (light glass). Example agency and client data, labelled. --}}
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
    <div class="rounded-[calc(var(--radius-panel)+6px)] border border-line-sky bg-paper/60 p-2 shadow-[var(--shadow-mock)] backdrop-blur">
        <div class="overflow-hidden rounded-[var(--radius-panel)] border border-line-sky bg-paper">
            <div class="mock-bar !px-4 !py-3">
                <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-linear-to-br from-cobalt to-indigo text-paper"><x-lucide name="layout-dashboard" class="size-4" /></span>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-ink">YourAgency Hosting</p>
                    <p class="truncate text-xs text-ink-soft">WHM · ns1.youragency.in · ns2.youragency.in</p>
                </div>
                <span class="hidden rounded-md bg-cobalt px-3 py-1.5 text-xs font-semibold text-paper sm:inline-flex sm:items-center sm:gap-1.5"><x-lucide name="plus" class="size-3.5" />Create account</span>
            </div>
            <div class="grid grid-cols-3 gap-px border-b border-line-sky bg-line-sky text-center">
                @foreach ([['Accounts', '23 of 50', 'text-cobalt'], ['Disk used', '61 of 200 GB', 'text-indigo'], ['Packages', '2', 'text-violet']] as [$k, $v, $tone])
                    <div class="bg-paper px-2 py-3"><p class="text-[11px] text-ink-soft">{{ $k }}</p><p class="font-display font-semibold {{ $tone }}">{{ $v }}</p></div>
                @endforeach
            </div>
            <table class="w-full text-left text-sm">
                <caption class="sr-only">Example client accounts</caption>
                <thead class="bg-cloud text-xs text-ink-soft"><tr><th class="px-4 py-2 font-medium" scope="col">Domain</th><th class="hidden px-2 py-2 font-medium xl:table-cell" scope="col">Package</th><th class="px-2 py-2 font-medium" scope="col">Disk</th><th class="px-4 py-2 text-right font-medium" scope="col">Status</th></tr></thead>
                <tbody class="divide-y divide-line-sky text-ink-soft">
                    @foreach ($accounts as [$domain, $pkg, $disk, $status])
                        <tr>
                            <td class="max-w-[8rem] truncate px-4 py-2.5 font-medium text-ink sm:max-w-[9rem]">{{ $domain }}</td>
                            <td class="hidden px-2 py-2.5 xl:table-cell">{{ $pkg }}</td>
                            <td class="px-2 py-2.5"><span class="flex items-center gap-2"><span class="hidden h-1.5 w-14 rounded-full bg-cobalt-tint sm:block"><span class="block h-1.5 rounded-full bg-linear-to-r from-cobalt to-indigo" style="width: {{ $disk }}%"></span></span><span class="price text-xs">{{ $disk }}%</span></span></td>
                            <td class="px-4 py-2.5 text-right">
                                @if ($status === 'active')
                                    <span class="pill-good"><span class="pill-dot"></span>Active</span>
                                @else
                                    <span class="pill-warn"><x-lucide name="pause" class="size-3" />Suspended</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="border-t border-line-sky px-4 py-2.5 text-[11px] text-ink-soft">Example agency. Your clients see only your brand.</p>
        </div>
    </div>
</figure>
