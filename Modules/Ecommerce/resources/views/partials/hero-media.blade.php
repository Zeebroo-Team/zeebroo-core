{{-- Hero image area: the slider when the store has slides, otherwise the banner. $plain hides the banner's own title (split hero shows it beside the image). --}}
@if($slides->isNotEmpty())
    <div class="sf-slider" id="sf-slider" aria-roledescription="carousel">
        @foreach($slides as $i => $slide)
            <div class="sf-slide{{ $i === 0 ? ' on' : '' }}{{ $slide->title || $slide->subtitle ? ' has-txt' : '' }}" aria-hidden="{{ $i === 0 ? 'false' : 'true' }}">
                <img src="{{ $slide->image_url }}" alt="{{ $slide->title }}" @if($i > 0) loading="lazy" @endif>
                {{-- "Image only" slide design: the whole slide is the link --}}
                <a class="sf-slide-link" href="{{ $slide->button_link ?: '#shop' }}" aria-label="{{ $slide->title ?: ($slide->button_text ?: 'Shop now') }}" @unless($slide->button_link) data-fresh @endunless></a>
                @if($slide->title || $slide->subtitle || $slide->button_text)
                    <div class="sf-slide-txt">
                        @if($slide->title)<h2>{{ $slide->title }}</h2>@endif
                        @if($slide->subtitle)<p>{{ $slide->subtitle }}</p>@endif
                        @if($slide->button_text)
                            <a class="sf-slide-btn" href="{{ $slide->button_link ?: '#shop' }}">{{ $slide->button_text }}</a>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
        @if($slides->count() > 1)
            <button class="sf-arrow prev" type="button" aria-label="Previous slide"><i class="fa fa-chevron-left"></i></button>
            <button class="sf-arrow next" type="button" aria-label="Next slide"><i class="fa fa-chevron-right"></i></button>
            <div class="sf-dots">
                @foreach($slides as $i => $slide)<button type="button" class="{{ $i === 0 ? 'on' : '' }}" aria-label="Slide {{ $i + 1 }}"></button>@endforeach
            </div>
        @endif
    </div>
@else
    <div class="sf-hero-in{{ $store->banner_url ? ' has-img' : '' }}">
        @if($store->banner_url)<img src="{{ $store->banner_url }}" alt="">@endif
        @unless($plain ?? false)
            <div class="sf-hero-txt">
                <h1>{{ $store->name }}</h1>
                @if($store->tagline)<p>{{ $store->tagline }}</p>@endif
                <a class="sf-slide-btn sf-hero-cta" href="#shop" data-fresh>Shop now <i class="fa fa-arrow-right"></i></a>
            </div>
        @endunless
    </div>
@endif
