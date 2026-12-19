<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class TelegramFolderResource extends JsonResource
{
    /**
     * @param \Illuminate\Http\Request $request
     * @return array<string, mixed> 資料夾層級、完整路徑與直屬檔案
     */
    public function toArray($request)
    {
        return Arr::only($this->resource, [
            'parent_id', 'name', 'folder_id', 'folder_name', 'files',
        ]);
    }
}
