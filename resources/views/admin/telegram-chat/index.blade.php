@extends('layouts.app')

@section('title', trans('telegram_chat.nav_label'))
@section('icon', 'comments')
@section('subtitle', trans('telegram_chat.subtitle'))

@section('content')

    {{-- ⚠ layout 的 @yield('css') 位在 <style> 標籤**內**，放 <link> 會整個失效
         （第一版踩到：編輯器變成沒有樣式的 static 區塊，長在頁面最底下看不到）。
         比照 shared-file 與 task-board，樣式表載在 content 開頭。 --}}
    <link rel="stylesheet"
          href="{{ asset('css/telegram-chat.css') }}?v={{ filemtime(public_path('css/telegram-chat.css')) }}">
    <link rel="stylesheet"
          href="{{ asset('css/telegram-chat-image-editor.css') }}?v={{ filemtime(public_path('css/telegram-chat-image-editor.css')) }}">
    <link rel="stylesheet"
          href="{{ asset('css/telegram-chat-mention.css') }}?v={{ filemtime(public_path('css/telegram-chat-mention.css')) }}">

    <link rel="stylesheet"
          href="{{ asset('css/telegram-chat-files.css') }}?v={{ filemtime(public_path('css/telegram-chat-files.css')) }}">

    <div id="telegram-chat-app"
         {{-- JSON_HEX_APOS：語系若出現單引號（英文縮寫），會提早結束這個 data 屬性 --}}
         data-i18n='@json(trans("telegram_chat"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-user-id="{{ Auth::id() }}"
         data-user-nickname="{{ Auth::user()->nickname }}"
         data-can-reply="{{ Auth::user()->hasPermission('telegram_chat.reply') ? '1' : '0' }}"
         data-can-delete="{{ Auth::user()->hasPermission('telegram_chat.delete') ? '1' : '0' }}"
         data-can-ignore="{{ Auth::user()->hasPermission('telegram_chat.ignore_manage') ? '1' : '0' }}"
         {{-- ⚠ 只管「動別人送出的訊息」；改自己的有 can-reply 就夠 --}}
         data-can-edit-others="{{ Auth::user()->hasPermission('telegram_chat.edit_others') ? '1' : '0' }}"
         data-auto-reply-available="{{ $autoReplyAvailable ? '1' : '0' }}"
         {{--
             取消勾選時那個 modal 的設定。
             `enabled` 關著時不問意圖、直接關掉 —— 沒有排程會幫他勾回來，問了也沒用。
         --}}
         data-resume-enabled="{{ Arr::get($autoReplyResume, 'enabled') ? '1' : '0' }}"
         data-resume-default="{{ Arr::get($autoReplyResume, 'default') }}"
         data-resume-presets="{{ implode(',', Arr::get($autoReplyResume, 'presets', [])) }}"
         data-resume-min="{{ Arr::get($autoReplyResume, 'min') }}"
         data-resume-max="{{ Arr::get($autoReplyResume, 'max') }}"
         data-resume-mode-temporary="{{ Arr::get($autoReplyResume, 'modes.TEMPORARY') }}"
         data-resume-mode-permanent="{{ Arr::get($autoReplyResume, 'modes.PERMANENT') }}"
         data-ws-key="{{ config('broadcasting.connections.pusher.key') }}"
         data-ws-host="{{ config('broadcasting.connections.pusher.options.host') }}"
         data-ws-port="{{ config('broadcasting.connections.pusher.options.port') }}"
         data-ws-scheme="{{ config('broadcasting.connections.pusher.options.scheme') }}">
        <p>Loading…</p>
    </div>

    <div class="modal fade" id="modal-tg-shared-files" tabindex="-1" aria-labelledby="tg-doc-title">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <span class="tg-doc-emblem"><i class="fas fa-folder-open" aria-hidden="true"></i></span>
                    <div>
                        <h5 class="modal-title" id="tg-doc-title">{{ trans('telegram_chat.documents.title') }}</h5>
                        <div class="tg-doc-target">{{ trans('telegram_chat.documents.to') }} <strong></strong></div>
                    </div>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="{{ trans('telegram_chat.documents.close') }}"></button>
                </div>
                <div class="tg-doc-toolbar">
                    <div class="tg-doc-spaces" role="group" aria-label="{{ trans('telegram_chat.documents.title') }}">
                        @foreach(['shared' => 'users', 'personal' => 'user'] as $space => $icon)
                            <button type="button" data-space="{{ $space }}" aria-pressed="{{ $space === 'shared' ? 'true' : 'false' }}">
                                <i class="fas fa-{{ $icon }}" aria-hidden="true"></i>{{ trans("telegram_chat.documents.{$space}") }}
                            </button>
                        @endforeach
                    </div>
                    <div class="tg-doc-search">
                        <i class="fas fa-search" aria-hidden="true"></i>
                        <input type="search" autocomplete="off" aria-label="{{ trans('telegram_chat.documents.search') }}" placeholder="{{ trans('telegram_chat.documents.search') }}">
                        <button type="button" data-clear hidden aria-label="{{ trans('telegram_chat.documents.clear') }}"><i class="fas fa-times"></i></button>
                    </div>
                </div>
                <div class="tg-doc-error" role="alert" hidden></div>
                <nav class="tg-doc-path" aria-label="{{ trans('telegram_chat.documents.folders') }}" aria-live="polite"></nav>
                <div class="tg-doc-browser">
                    <section class="tg-doc-folders" hidden></section>
                    <section class="tg-doc-files"></section>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    {{-- pusher.min.js 由 layout 載（sidebar 的未讀數也要用），這裡不重複載入 --}}
    <script src="{{ asset('js/telegram-chat/state.js') }}?v={{ filemtime(public_path('js/telegram-chat/state.js')) }}"></script>
    <script src="{{ asset('js/telegram-chat/layout.js') }}?v={{ filemtime(public_path('js/telegram-chat/layout.js')) }}"></script>
    <script src="{{ asset('js/telegram-chat/messages.js') }}?v={{ filemtime(public_path('js/telegram-chat/messages.js')) }}"></script>
    <script src="{{ asset('js/telegram-chat/reactions.js') }}?v={{ filemtime(public_path('js/telegram-chat/reactions.js')) }}"></script>
    <script src="{{ asset('js/telegram-chat/swipe-reply.js') }}?v={{ filemtime(public_path('js/telegram-chat/swipe-reply.js')) }}"></script>
    <script src="{{ asset('js/telegram-chat/emoji.js') }}?v={{ filemtime(public_path('js/telegram-chat/emoji.js')) }}"></script>
    {{-- 必須排在 input.js 之前：點圖片時要看得到 T.openImageEditor --}}
    <script src="{{ asset('js/telegram-chat/image-editor.js') }}?v={{ filemtime(public_path('js/telegram-chat/image-editor.js')) }}"></script>
    {{-- 同樣要排在 input.js 之前：輸入區建好時要能呼叫 T.bindMention --}}
    <script src="{{ asset('js/telegram-chat/mention.js') }}?v={{ filemtime(public_path('js/telegram-chat/mention.js')) }}"></script>
    <script src="{{ asset('js/telegram-chat/file-picker.js') }}?v={{ filemtime(public_path('js/telegram-chat/file-picker.js')) }}"></script>
    <script src="{{ asset('js/telegram-chat/input.js') }}?v={{ filemtime(public_path('js/telegram-chat/input.js')) }}"></script>
    <script src="{{ asset('js/telegram-chat/quick-reply.js') }}?v={{ filemtime(public_path('js/telegram-chat/quick-reply.js')) }}"></script>
    {{-- 必須排在 main.js 之前：renderHeader 實際執行時要看得到 T.openIgnorePanel --}}
    <script src="{{ asset('js/telegram-chat/ignore-member.js') }}?v={{ filemtime(public_path('js/telegram-chat/ignore-member.js')) }}"></script>
    {{-- 改掉／撤回已送出的訊息（2026-11-25）。⚠ 要排在 messages.js 之後 --}}
    <script src="{{ asset('js/telegram-chat/edit-recall.js') }}?v={{ filemtime(public_path('js/telegram-chat/edit-recall.js')) }}"></script>
    {{-- 點引用跳到原訊息（2026-12-03）。⚠ 要排在 messages.js 之後：用到 T.DEEP_PAGE_SIZE --}}
    <script src="{{ asset('js/telegram-chat/quote-jump.js') }}?v={{ filemtime(public_path('js/telegram-chat/quote-jump.js')) }}"></script>
    <script src="{{ asset('js/telegram-chat/main.js') }}?v={{ filemtime(public_path('js/telegram-chat/main.js')) }}"></script>
@endsection
