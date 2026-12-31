<?php

namespace App\Domain\Effects;

use App\Domain\Lifecycle\LetterService;
use App\Models\WorkflowInstance;
use Illuminate\Database\Eloquent\Model;

class OfferEffect extends SimpleEffect
{
    public function __construct(private LetterService $letters) {}

    public function submitting(Model $o): array
    {
        $c = $o->jobApplication->candidate;

        return ['title' => 'Offer: '.trim("$c->first_name $c->last_name").' for '.$o->jobApplication->vacancy->title, 'amount' => $o->annual_ctc, 'employee_id' => null];
    }

    public function approved(Model $o, WorkflowInstance $instance): void
    {
        $o->jobApplication->update(['stage' => 'offered']);
        $this->letters->issueForOffer($o);
    }
}
