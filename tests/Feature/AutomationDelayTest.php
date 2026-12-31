<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\AutomationEditor\Jobs\ResumeAutomationJob;
use Modules\AutomationEditor\Models\AutomationFlow;
use Modules\AutomationEditor\Models\AutomationRun;
use Modules\AutomationEditor\Services\AutomationRunnerService;
use Modules\Business\Models\Business;
use Modules\Pos\Models\PosNotification;

// Automations: a Delay box really waits, and one failed step makes the whole run failed.
beforeEach(function () {
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id')->nullable();
        $t->string('name');
        $t->timestamps();
        $t->softDeletes();
    });
    foreach ([
        'AutomationEditor/database/migrations/2026_07_25_100000_create_automation_flows_table.php',
        'AutomationEditor/database/migrations/2026_07_25_100100_create_automation_runs_table.php',
        'AutomationEditor/database/migrations/2026_09_10_100000_add_trigger_config_to_automation_flows_table.php',
        'Pos/database/migrations/2026_09_03_100000_create_pos_notifications_table.php',
        'Pos/database/migrations/2026_09_03_110000_add_dismissed_at_to_pos_notifications_table.php',
        'Pos/database/migrations/2026_10_07_100000_add_user_id_to_pos_notifications_table.php',
        'Pos/database/migrations/2026_11_07_100000_add_action_url_to_pos_notifications_table.php',
    ] as $file) {
        (require base_path('Modules/'.$file))->up();
    }
    Queue::fake();
    $this->travelTo('2026-12-31 10:00:00');
    Business::unguarded(fn () => Business::query()->insert(['id' => 7, 'name' => 'ABC']));

    $this->alert = fn (string $text) => ['type' => 'action', 'config' => ['action' => 'send_notification', 'notif_title' => 'Hi', 'message' => $text]];
    $this->delay = fn ($n, string $unit = 'days') => ['type' => 'delay', 'config' => ['duration' => $n, 'unit' => $unit]];
    // $boxes: id => data, $lines: [from, to]
    $this->flow = function (array $boxes, array $lines) {
        $nodes = ['1' => ['id' => 1, 'data' => ['type' => 'trigger', 'config' => ['trigger' => 'sale.created']], 'outputs' => ['output_1' => ['connections' => []]]]];
        foreach ($boxes as $id => $data) {
            $nodes[(string) $id] = ['id' => $id, 'data' => $data, 'outputs' => ['output_1' => ['connections' => []]]];
        }
        foreach ($lines as [$from, $to]) {
            $nodes[(string) $from]['outputs']['output_1']['connections'][] = ['node' => (string) $to, 'output' => 'input_1'];
        }

        return AutomationFlow::create(['business_id' => 7, 'name' => 'F', 'is_active' => true, 'trigger_type' => 'sale.created', 'flow_data' => ['drawflow' => ['drawflow' => ['Home' => ['data' => $nodes]]]]]);
    };
    $this->fire = fn () => app(AutomationRunnerService::class)->dispatch('sale.created', Business::find(7), ['event' => 'sale.created', 'sale' => ['reference' => 'INV-1']]);
    $this->jobs = fn () => Queue::pushed(ResumeAutomationJob::class)->values();
    $this->work = fn (ResumeAutomationJob $job) => $job->handle(app(AutomationRunnerService::class));
    $this->texts = fn () => PosNotification::orderBy('id')->pluck('message')->all();
});

it('waits, then goes on with the same data', function () {
    ($this->flow)([2 => ($this->alert)('now'), 3 => ($this->delay)('2'), 4 => ($this->alert)('later {{sale.reference}}')], [[1, 2], [2, 3], [3, 4]]);
    ($this->fire)();

    expect(($this->texts)())->toBe(['now'])->and(AutomationRun::first()->status)->toBe('waiting');
    $job = ($this->jobs)()->sole();
    expect($job->delay->toDateTimeString())->toBe('2027-01-02 10:00:00');

    ($this->work)($job);
    $run = AutomationRun::first();
    expect(($this->texts)())->toBe(['now', 'later INV-1'])->and($run->status)->toBe('success')
        ->and(array_column($run->result, 'type'))->toBe(['action', 'delay', 'action'])->and($run->result[1]['note'])->toBe('Waited 2 days');
});

it('never goes on twice from the same delay', function () {
    ($this->flow)([3 => ($this->delay)('5', 'minutes'), 4 => ($this->alert)('later')], [[1, 3], [3, 4]]);
    ($this->fire)();
    $job = ($this->jobs)()->sole();
    ($this->work)($job);
    ($this->work)($job);
    expect(($this->texts)())->toBe(['later']);
});

it('stops when the flow is turned off or deleted during the wait', function (Closure $change, string $note) {
    $flow = ($this->flow)([3 => ($this->delay)('1'), 4 => ($this->alert)('later')], [[1, 3], [3, 4]]);
    ($this->fire)();
    $change($flow);
    ($this->work)(($this->jobs)()->sole());
    $run = AutomationRun::first();
    expect(($this->texts)())->toBe([])->and($run->result[0]['note'])->toContain($note)->and($run->result[0]['state'])->toBe('stopped')->and($run->status)->toBe('success');
})->with([
    'off'     => [fn ($flow) => $flow->update(['is_active' => false]), 'turned off'],
    'deleted' => [fn ($flow) => $flow->delete(), 'deleted'],
]);

it('stays waiting until every delay is done, also two after each other', function () {
    ($this->flow)([2 => ($this->delay)('1', 'hours'), 3 => ($this->delay)('3', 'hours'), 4 => ($this->alert)('a'), 5 => ($this->delay)('1', 'hours'), 6 => ($this->alert)('b')], [[1, 2], [1, 3], [2, 4], [3, 5], [5, 6]]);
    ($this->fire)();
    [$one, $two] = ($this->jobs)()->all();
    ($this->work)($one);
    expect(AutomationRun::first()->status)->toBe('waiting');
    ($this->work)($two);
    expect(AutomationRun::first()->status)->toBe('waiting')->and(($this->texts)())->toBe(['a']);
    ($this->work)(($this->jobs)()->last());
    expect(AutomationRun::first()->status)->toBe('success')->and(($this->texts)())->toBe(['a', 'b']);
});

it('marks the run failed when a step fails, before or after a delay', function () {
    $bad = ['type' => 'action', 'config' => ['action' => 'send_email', 'to' => 'nobody']];
    ($this->flow)([2 => $bad, 3 => ($this->alert)('still sent')], [[1, 2], [2, 3]]);
    ($this->flow)([2 => ($this->delay)('1'), 3 => $bad], [[1, 2], [2, 3]]);
    ($this->fire)();
    ($this->work)(($this->jobs)()->sole());
    foreach (AutomationRun::all() as $run) {
        expect($run->status)->toBe('failed')->and($run->error_message)->toContain('Invalid email address');
    }
    expect(($this->texts)())->toBe(['still sent']);
});

it('does not wait without a time, and a line back to an earlier box does not repeat', function () {
    ($this->flow)([2 => ($this->delay)(null), 3 => ($this->alert)('once')], [[1, 2], [2, 3], [3, 2]]);
    ($this->fire)();
    Queue::assertNothingPushed();
    expect(($this->texts)())->toBe(['once'])->and(AutomationRun::first()->status)->toBe('success');
});
