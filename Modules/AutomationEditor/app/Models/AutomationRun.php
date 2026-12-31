<?php

namespace Modules\AutomationEditor\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomationRun extends Model
{
    public const STATUS_RUNNING = 'running';
    public const STATUS_WAITING = 'waiting'; // a Delay box is waiting
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED  = 'failed';

    protected $table = 'automation_runs';

    protected $fillable = [
        'flow_id', 'status', 'trigger_payload', 'result', 'error_message',
    ];

    protected function casts(): array
    {
        return [
            'trigger_payload' => 'array',
            'result'          => 'array',
        ];
    }

    public function flow(): BelongsTo
    {
        return $this->belongsTo(AutomationFlow::class, 'flow_id');
    }
}
