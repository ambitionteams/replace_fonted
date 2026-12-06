{{-- Product mega-menu panels for the given $keys (hosting, cloud, security). Data from the layout: $menu, $productLink, $icons. --}}
                    @foreach ($keys as $key)
                        @php $section = $menu[$key]; @endphp
                        <li data-menu-item>
                            <button type="button" data-menu-trigger aria-expanded="false" aria-controls="menu-{{ $key }}"
                                    class="flex items-center gap-1 whitespace-nowrap rounded-md px-2.5 py-2 hover:bg-ice aria-expanded:text-cobalt 2xl:px-3">
                                {{ $section['label'] }} <x-icon.chevron class="size-4 text-ink-soft" />
                            </button>
                            <div id="menu-{{ $key }}" data-menu-panel>
                                <div class="mx-auto grid max-w-3xl grid-cols-[1fr_16rem] overflow-hidden rounded-[var(--radius-panel)] border border-line bg-paper shadow-[0_24px_64px_-24px_rgb(15_23_42/0.35)]">
                                    <ul class="space-y-1 p-3">
                                        @foreach ($section['groups'] as $group)
                                            @php $item = $productLink($group); @endphp
                                            <li>
                                                <a href="{{ $item['url'] }}" class="group flex items-start gap-4 rounded-lg p-4 hover:bg-ice">
                                                    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-cobalt-tint text-cobalt group-hover:bg-cobalt group-hover:text-paper">
                                                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icons[$group] ?? '' }}"/></svg>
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
                                    <div class="flex flex-col justify-between gap-6 border-l border-line-sky bg-cloud p-6 text-sm font-normal">
                                        <div>
                                            <p class="font-display text-base font-semibold text-ink">Not sure which plan fits?</p>
                                            <p class="mt-2">Tell us about your site and traffic. An engineer replies within one working day.</p>
                                        </div>
                                        <a href="{{ route('contact') }}" class="btn-soft py-2 text-sm">Talk to sales</a>
                                    </div>
                                </div>
                            </div>
                        </li>
                    @endforeach
