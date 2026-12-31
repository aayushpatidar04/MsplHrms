<?php

namespace App\Domain\Lifecycle;

use App\Domain\Notifications\Outbox;
use App\Models\Employee;
use App\Models\JobOffer;
use App\Models\Letter;
use App\Models\LetterTemplate;
use App\Support\Clock;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Cache;

class LetterService
{
    public function __construct(private Outbox $outbox) {}

    public function issue(string $code, Employee $employee, array $extra = []): ?Letter
    {
        $employee->load(['company', 'branch', 'department', 'designation']);

        return $this->create($code, [
            'employee_name' => $employee->full_name, 'employee_code' => $employee->employee_code, 'designation' => $employee->designation?->name, 'department' => $employee->department?->name,
            'branch' => $employee->branch?->name, 'company' => $employee->company?->legal_name ?: $employee->company?->name, 'joining_date' => $employee->joining_date?->format('d/m/Y'),
            'last_working_day' => $employee->last_working_day?->format('d/m/Y'), 'confirmation_date' => $employee->confirmation_date?->format('d/m/Y'),
        ] + $extra, ['employee_id' => $employee->id], $employee->user?->id);
    }

    public function issueForOffer(JobOffer $offer): ?Letter
    {
        $offer->load(['jobApplication.candidate', 'jobApplication.vacancy.designation', 'jobApplication.vacancy.branch.company']);
        $v = $offer->jobApplication->vacancy;
        $c = $offer->jobApplication->candidate;

        return $this->create('OFFER', ['employee_name' => trim("$c->first_name $c->last_name"), 'designation' => $v->designation->name, 'branch' => $v->branch->name, 'company' => $v->branch->company->name,
            'joining_date' => $offer->joining_date->format('d/m/Y'), 'annual_ctc' => number_format((float) $offer->annual_ctc, 2)], ['job_offer_id' => $offer->id], null);
    }

    public function pdf(Letter $letter): string
    {
        return Pdf::loadView('pdf.letter', ['letter' => $letter])->setPaper('a4')->output();
    }

    private function create(string $code, array $vars, array $owner, ?int $userId): ?Letter
    {
        $template = LetterTemplate::query()->where('code', $code)->where('is_active', true)->first();
        if (! $template) {
            return null;
        }
        $fill = fn (string $text) => preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($vars[$m[1]] ?? ''), $text);

        return Cache::lock('letter-number', 10)->block(5, function () use ($template, $fill, $owner, $userId, $code) {
            $fy = Clock::financialYear(Clock::today());
            $prefix = sprintf('MSPL/%s/%d-%02d/', $code, $fy, ($fy + 1) % 100);
            $last = Letter::query()->where('letter_number', 'like', "$prefix%")->orderByDesc('id')->value('letter_number');
            $number = $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
            $letter = Letter::query()->create($owner + ['letter_template_id' => $template->id, 'letter_number' => $number, 'issued_on' => Clock::today(), 'subject' => $fill($template->subject), 'body' => $fill($template->body), 'issued_by' => auth()->id()]);
            $this->outbox->notify('document.letter', [$userId], ['letter' => $template->name], "/r/letters/$letter->id", 'letters', $letter->id);

            return $letter;
        });
    }
}
