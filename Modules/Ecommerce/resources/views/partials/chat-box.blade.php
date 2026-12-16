        {{-- Chat box: button, greeting bubble and chat window; partials/chat-script fills the messages.
             Used by the built-in design and the chat box added to a custom template. Needs $store and $chat. --}}
        @php
            $chatName = $chat['name'] ?: $store->name;
            // Chat colour: the owner's pick, or the look's brand colour. Text and icons on it stay readable.
            $chatVars = '--cc:' . ($chat['color'] ?: 'var(--accent)')
                . ';--cc-on:' . ($chat['color'] ? \Modules\Ecommerce\Models\Store::readableOn($chat['color']) : 'var(--on-accent)')
                . ($chat['icon_color'] ? ';--cc-icx:' . $chat['icon_color'] : '');
        @endphp
        <div class="sf-chat pos-{{ $chat['position'] }} btn-{{ $chat['button_size'] }} shape-{{ $chat['button_shape'] }} win-{{ $chat['window_size'] }} box-{{ $chat['window_shape'] ?? 'rounded' }}" id="sf-chat" style="{{ $chatVars }}">
            <div class="sf-chat-win" id="sf-chat-win" role="dialog" aria-label="Chat with {{ $chatName }}">
                <header class="sf-chat-head">
                    <span class="sf-chat-av">
                        @if($chat['avatar'] === 'logo' && $store->logo_url)<img src="{{ $store->logo_url }}" alt="">@else<i class="fa {{ $chat['avatar'] === 'logo' ? 'fa-headset' : $chat['avatar'] }}"></i>@endif
                    </span>
                    <div class="sf-chat-who"><b>{{ $chatName }}</b><small><i></i> Online - we reply right away</small></div>
                    <button class="sf-chat-x" id="sf-chat-x" type="button" aria-label="Close chat">&times;</button>
                    <div class="sf-chat-hello" id="sf-chat-hello"></div>
                </header>
                <div class="sf-chat-body" id="sf-chat-body" aria-live="polite"></div>
                <div class="sf-chat-sugg" id="sf-chat-sugg" aria-label="Suggested questions"></div>
                <form class="sf-chat-form" id="sf-chat-form" autocomplete="off">
                    <input type="text" id="sf-chat-in" maxlength="300" placeholder="Type your question..." aria-label="Your question">
                    <button type="submit" aria-label="Send"><i class="fa fa-paper-plane"></i></button>
                </form>
            </div>
            <button class="sf-chat-btn" id="sf-chat-btn" type="button" aria-expanded="false" aria-controls="sf-chat-win" aria-label="Chat with us">
                <i class="fa {{ $chat['icon'] }} ic-open"></i><i class="fa fa-xmark ic-x"></i><span class="sf-chat-lbl">{{ $chat['button_text'] }}</span><i class="sf-chat-ping"></i>
            </button>
        </div>
