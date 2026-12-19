<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class TelegramConversationResource extends JsonResource
{
    /**
     * @param \Illuminate\Http\Request $request
     * @return array<string, mixed> 對話摘要與目前回覆狀態
     */
    public function toArray($request)
    {
        return Arr::only($this->resource, [
            'id', 'chat_id', 'title', 'preview', 'on_duty_users', 'auto_reply',
            'auto_reply_running', 'auto_reply_resume_at', 'last_message_at', 'unread_count',
        ]);
    }
}
