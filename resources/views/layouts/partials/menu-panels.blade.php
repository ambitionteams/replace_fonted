{{-- Product mega-menu panels for the given $keys (hosting, cloud, security). Data from the layout: $menu, $productLink, $icons (Lucide names, config ambition.group_icons). --}}
                    @foreach ($keys as $key)
                        @php $section = $menu[$key]; @endphp
                        <li data-menu-item>
                            <button type="button" data-menu-trigger aria-expanded="false" aria-controls="menu-{{ $key }}"
                                    class="flex h-9.5 items-center gap-0.5 whitespace-nowrap rounded-lg px-[0.3rem] transition-colors min-[400px]:px-2 sm:px-2.5 hover:bg-cloud hover:text-cobalt aria-expanded:bg-cloud aria-expanded:text-cobalt 2xl:px-3">
                                {{ $section['label'] }} <x-icon.chevron class="size-4 text-ink-soft max-[400px]:size-3.5" />
                            </button>
                            <div id="menu-{{ $key }}" data-menu-panel>
                                <div class="mx-auto grid max-w-3xl overflow-hidden max-lg:max-h-[calc(100dvh-8rem)] max-lg:overflow-y-auto md:grid-cols-[1fr_16rem] rounded-xl border border-line-sky bg-paper shadow-[var(--shadow-mock)]">
                                    <ul class="space-y-1 p-3">
                                        @foreach ($section['groups'] as $group)
                                            @php $item = $productLink($group); @endphp
                                            <li>
                                                <a href="{{ $item['url'] }}" class="group flex items-start gap-4 rounded-lg p-3.5 transition-colors hover:bg-cloud">
                                                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt ring-1 ring-inset ring-cobalt/10 transition-colors group-hover:bg-cobalt group-hover:text-paper">
                                                        <x-lucide :name="$icons[$group] ?? 'server'" class="size-5" />
                                                    </span>
                                                    <span class="min-w-0 flex-1">
                                                        <span class="flex items-baseline justify-between gap-3">
                                                            <span class="font-display text-base font-semibold text-ink group-hover:text-cobalt">{{ $item['name'] }}</span>
                                                            @if ($item['slug'])
                                                                <span class="shrink-0 text-sm font-medium text-ink-soft">from <x-price :plan="$item['slug']" class="font-bold text-ink" />{{ $item['unit'] }}</span>
                                                            @endif
                                                        </span>
                                                        <span class="mt-0.5 block text-sm font-normal text-ink-soft">{{ $item['desc'] }}</span>
                                                    </span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <div class="flex flex-col justify-between gap-6 border-line-sky bg-cloud p-6 max-md:border-t md:border-l text-sm font-normal">
                                        <div>
                                            <p class="font-display text-base font-semibold text-ink">Not sure which plan fits?</p>
                                            <p class="mt-2">Tell us about your site and traffic. We reply within 30 minutes during business hours.</p>
                                        </div>
                                        <a href="{{ route('sales') }}" class="btn-soft py-2 text-sm">Talk to sales</a>
                                    </div>
                                </div>
                            </div>
                        </li>
                    @endforeach
