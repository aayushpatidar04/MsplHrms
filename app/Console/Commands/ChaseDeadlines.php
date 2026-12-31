<?php

namespace App\Console\Commands;

use App\Domain\Notifications\Outbox;
use App\Domain\Notifications\OutboxRelay;
use App\Domain\Workflow\WorkflowEngine;
use App\Models\Ticket;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ChaseDeadlines extends Command
{
    protected $signature = 'hrms:chase';

    protected $description = 'Approval reminders and escalations, helpdesk escalations, and a sweep of undelivered outbox events.';

    public function handle(WorkflowEngine $engine, Outbox $outbox, OutboxRelay $relay): int
    {
        $c = $engine->chaseDeadlines();
        $tickets = Ticket::query()->with(['assignee.user', 'assignee.reportingManager.user'])->whereIn('status', ['open', 'in_progress', 'reopened'])->where('due_at', '<', now())->whereNull('escalated_at')->get();
        foreach ($tickets as $t) {
            DB::transaction(function () use ($t, $outbox) {
                $t->forceFill(['escalated_at' => now()])->save();
                $outbox->notify('ticket.escalated', [$t->assignee?->user?->id, $t->is_confidential ? null : $t->assignee?->reportingManager?->user?->id], ['number' => $t->ticket_number], "/r/tickets/$t->id", 'tickets', $t->id);
            });
        }
        $this->line("reminded {$c['reminded']}, escalated {$c['escalated']}, tickets {$tickets->count()}, relayed {$relay->run()}");

        return self::SUCCESS;
    }
}
