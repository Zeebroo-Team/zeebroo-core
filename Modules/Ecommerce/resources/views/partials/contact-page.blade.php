{{--
  The Contact us page (#contact), built in Website Design → Contact page.
  In: $store, $wa, $cp (Store::resolvedContactPage), $L (layout), $cBlock (the Contact homepage section, for its title).
  Called with $part = null for the whole page; the page includes this file again for each piece
  (details, map, branches, form) so every layout reuses the same pieces.
  Layouts (ct-*): cards, split, map, branches, minimal.
--}}
@php
    use Modules\Ecommerce\Models\Store;
    $part    = $part ?? null;
    $variant = $L['contact'] ?? 'cards';
    $telOf   = fn ($n) => preg_replace('/[^0-9+]/', '', (string) $n);
    $mapText = $cp['map'] ?: ($store->address ?: null);
    $mapSrc  = $cp['show_map'] ? Store::mapSrc($mapText) : null;
    $mapLink = $store->map_url ?: Store::mapLink($mapText);
    $hasDetails = $cp['show_details'] && ($store->contact_phone || $wa || $store->contact_email || $store->address || $store->business_hours);
    $branches   = $cp['branches'];
@endphp

@if($part === 'details')
    {{-- Contact cards from Store Setup → Contact --}}
    <div class="sf-contact-grid">
        @if($store->contact_phone)
            <a class="sf-contact-card" href="tel:{{ $telOf($store->contact_phone) }}"><i class="fa fa-phone"></i><span><b>Call us</b>{{ $store->contact_phone }}</span></a>
        @endif
        @if($wa)
            <a class="sf-contact-card wa" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i><span><b>WhatsApp</b>{{ $store->whatsapp_number }}</span></a>
        @endif
        @if($store->contact_email)
            <a class="sf-contact-card" href="mailto:{{ $store->contact_email }}"><i class="fa fa-envelope"></i><span><b>Email</b>{{ $store->contact_email }}</span></a>
        @endif
        @if($store->address)
            <a class="sf-contact-card" href="{{ $mapLink ?: '#contact' }}" @if($mapLink) target="_blank" rel="noopener" @endif><i class="fa fa-location-dot"></i><span><b>Visit us</b>{{ $store->address }}@if($mapLink)<em>Open in Maps <i class="fa fa-arrow-up-right-from-square"></i></em>@endif</span></a>
        @endif
        @if($store->business_hours)
            <div class="sf-contact-card"><i class="fa fa-clock"></i><span><b>Opening hours</b><span class="sf-pre">{{ $store->business_hours }}</span></span></div>
        @endif
    </div>

@elseif($part === 'line')
    {{-- One short line of details (Simple form layout) --}}
    <div class="sf-cline">
        @if($store->contact_phone)<a href="tel:{{ $telOf($store->contact_phone) }}"><i class="fa fa-phone"></i> {{ $store->contact_phone }}</a>@endif
        @if($wa)<a href="{{ $wa }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>@endif
        @if($store->contact_email)<a href="mailto:{{ $store->contact_email }}"><i class="fa fa-envelope"></i> {{ $store->contact_email }}</a>@endif
        @if($store->address)<a href="{{ $mapLink ?: '#contact' }}" @if($mapLink) target="_blank" rel="noopener" @endif><i class="fa fa-location-dot"></i> {{ $store->address }}</a>@endif
        @if($store->business_hours)<span><i class="fa fa-clock"></i> <span class="sf-pre">{{ $store->business_hours }}</span></span>@endif
    </div>

@elseif($part === 'map')
    @if($mapSrc)
        <div class="sf-cmap"><iframe src="{{ $mapSrc }}" title="Map - {{ $store->name }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe></div>
    @endif

@elseif($part === 'branches')
    @if(count($branches))
        <div class="sf-cbranches{{ ($withMaps ?? false) ? ' with-maps' : '' }}">
            @if(! ($withMaps ?? false))<h2 class="sf-csub">Our branches</h2>@endif
            <div class="sf-cbranch-grid">
                @foreach($branches as $br)
                    @php
                        $brMap  = $br['map'] ?: $br['address'];
                        $brSrc  = ($withMaps ?? false) ? Store::mapSrc($brMap) : null;
                        $brLink = Store::mapLink($brMap);
                    @endphp
                    <article class="sf-cbranch">
                        @if($brSrc)<div class="sf-cmap sm"><iframe src="{{ $brSrc }}" title="Map - {{ $br['name'] ?: $br['address'] }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe></div>@endif
                        <div class="sf-cbranch-in">
                            <h3><i class="fa fa-shop"></i> {{ $br['name'] ?: $br['address'] }}</h3>
                            @if($br['address'] && $br['name'])<p><i class="fa fa-location-dot"></i> {{ $br['address'] }}</p>@endif
                            @if($br['phone'])<p><i class="fa fa-phone"></i> <a href="tel:{{ $telOf($br['phone']) }}">{{ $br['phone'] }}</a></p>@endif
                            @if($br['email'])<p><i class="fa fa-envelope"></i> <a href="mailto:{{ $br['email'] }}">{{ $br['email'] }}</a></p>@endif
                            @if($br['hours'])<p><i class="fa fa-clock"></i> <span class="sf-pre">{{ $br['hours'] }}</span></p>@endif
                            @if($brLink)<a class="sf-cbranch-go" href="{{ $brLink }}" target="_blank" rel="noopener">Get directions <i class="fa fa-arrow-up-right-from-square"></i></a>@endif
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    @endif

@elseif($part === 'form')
    @if($cp['form_on'])
        <div class="sf-cform-wrap">
            <form class="sf-form sf-cform" novalidate>
                @if($cp['form_title'])<h2 class="sf-csub">{{ $cp['form_title'] }}</h2>@endif
                @if($cp['form_intro'])<p class="sf-muted sf-cform-intro">{{ $cp['form_intro'] }}</p>@endif
                <div class="sf-cform-grid">
                    @foreach($cp['fields'] as $f)
                        @php $id = 'sf-cf-' . $f['key']; $req = $f['required'] ? ' *' : ''; @endphp
                        <div class="sf-cf {{ $f['width'] === 'half' && ! in_array($f['type'], ['textarea', 'checkbox'], true) ? 'half' : 'full' }}" data-cf="{{ $f['key'] }}">
                            @if($f['type'] === 'checkbox')
                                <label class="sf-xcheck"><input type="checkbox" name="{{ $f['key'] }}" value="1" @if($f['required']) required @endif> {{ $f['label'] }}{{ $req }}</label>
                            @else
                                <label for="{{ $id }}">{{ $f['label'] }}{{ $req }}</label>
                                @if($f['type'] === 'textarea')
                                    <textarea id="{{ $id }}" name="{{ $f['key'] }}" rows="5" maxlength="5000" placeholder="{{ $f['placeholder'] }}" @if($f['required']) required @endif></textarea>
                                @elseif($f['type'] === 'select')
                                    <select id="{{ $id }}" name="{{ $f['key'] }}" @if($f['required']) required @endif>
                                        <option value="">{{ $f['placeholder'] ?: 'Choose...' }}</option>
                                        @foreach($f['options'] as $o)<option>{{ $o }}</option>@endforeach
                                    </select>
                                @else
                                    @php $type = ['email' => 'email', 'phone' => 'tel', 'number' => 'number', 'date' => 'date'][$f['type']] ?? 'text'; @endphp
                                    <input id="{{ $id }}" type="{{ $type }}" name="{{ $f['key'] }}" maxlength="255" placeholder="{{ $f['placeholder'] }}" @if($f['required']) required @endif
                                        @if($f['type'] === 'email') autocomplete="email" @elseif($f['type'] === 'phone') autocomplete="tel" inputmode="tel" @elseif($f['key'] === 'name') autocomplete="name" @endif>
                                @endif
                            @endif
                            <small class="sf-cf-err"></small>
                        </div>
                    @endforeach
                    @if(count($branches) > 1 && $cp['branch_field'])
                        <div class="sf-cf full">
                            <label for="sf-cf-branch">Branch</label>
                            <select id="sf-cf-branch" name="__branch">
                                <option value="">Any branch</option>
                                @foreach($branches as $br)@if($br['name'])<option>{{ $br['name'] }}</option>@endif @endforeach
                            </select>
                        </div>
                    @endif
                </div>
                {{-- Trap for spam robots: hidden from people, so it stays empty --}}
                <div class="sf-hp" aria-hidden="true"><label>Website <input type="text" name="__website" tabindex="-1" autocomplete="off"></label></div>
                <div class="sf-msg sf-cform-msg"></div>
                <button class="sf-primary" type="submit"><i class="fa fa-paper-plane"></i> {{ $cp['submit_text'] }}</button>
            </form>
            <div class="sf-cform-done" hidden>
                <i class="fa fa-circle-check"></i>
                <p class="sf-cform-done-txt">{{ $cp['success'] }}</p>
                <button type="button" class="sf-link-btn" data-cform-again>Send another message</button>
            </div>
        </div>
    @endif

@else
    {{-- ── The whole page ── --}}
    @php
        $heading  = $cp['heading'] ?: (($cBlock['title'] ?? null) ?: 'Contact us');
        $self     = 'ecommerce::partials.contact-page';
        $pass     = ['cp' => $cp, 'cBlock' => $cBlock ?? null];
        $nothing  = ! $hasDetails && ! $cp['form_on'] && ! $mapSrc && ! count($branches);
    @endphp
    <section class="sf-block sf-contact sf-cpage v-{{ $variant }}">
        @if($variant === 'map' && $mapSrc)
            <div class="sf-cpage-hero">@include($self, $pass + ['part' => 'map'])</div>
        @endif

        <header class="sf-cpage-head">
            <h1>{{ $heading }}</h1>
            @if($cp['intro'])<p class="sf-cpage-intro">{{ $cp['intro'] }}</p>@endif
        </header>

        @switch($variant)
            @case('split')
                <div class="sf-cpage-cols">
                    <div class="sf-cpage-side">
                        @if($hasDetails)@include($self, $pass + ['part' => 'details'])@endif
                        @include($self, $pass + ['part' => 'map'])
                        @include($self, $pass + ['part' => 'branches'])
                    </div>
                    @include($self, $pass + ['part' => 'form'])
                </div>
                @break

            @case('map')
                <div class="sf-cpage-cols">
                    @include($self, $pass + ['part' => 'form'])
                    <div class="sf-cpage-side">@if($hasDetails)@include($self, $pass + ['part' => 'details'])@endif</div>
                </div>
                @include($self, $pass + ['part' => 'branches'])
                @break

            @case('branches')
                @if(count($branches))
                    @include($self, $pass + ['part' => 'branches', 'withMaps' => true])
                @else
                    @include($self, $pass + ['part' => 'map'])
                @endif
                <div class="sf-cpage-cols">
                    @include($self, $pass + ['part' => 'form'])
                    <div class="sf-cpage-side">@if($hasDetails)@include($self, $pass + ['part' => 'details'])@endif</div>
                </div>
                @break

            @case('minimal')
                @if($hasDetails)@include($self, $pass + ['part' => 'line'])@endif
                @include($self, $pass + ['part' => 'form'])
                @include($self, $pass + ['part' => 'branches'])
                @include($self, $pass + ['part' => 'map'])
                @break

            @default
                @if($hasDetails)@include($self, $pass + ['part' => 'details'])@endif
                <div class="sf-cpage-cols{{ $mapSrc && $cp['form_on'] ? '' : ' one' }}">
                    @include($self, $pass + ['part' => 'map'])
                    @include($self, $pass + ['part' => 'form'])
                </div>
                @include($self, $pass + ['part' => 'branches'])
        @endswitch

        @if($nothing)<p class="sf-muted">Contact details will appear here soon.</p>@endif
    </section>
@endif
