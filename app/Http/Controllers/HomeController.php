<?php

namespace App\Http\Controllers;

use App\Domain\Dashboard\DashboardService;
use App\Domain\Resources\Access;
use App\Domain\Resources\DomainHooks;
use App\Domain\Security\DataScope;
use App\Models\Employee;
use App\Models\HrmsNotification;
use App\Support\Clock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function dashboard(Request $request, DashboardService $dashboard): Response
    {
        return Inertia::render('Dashboard', ['dash' => fn () => $dashboard->data($request->user(), $request->session()->get('unit', []))]);
    }

    /** Company / branch / department selector in the top bar. */
    public function unit(Request $request): RedirectResponse
    {
        $request->session()->put('unit', array_filter($request->validate(['company_id' => 'nullable|integer', 'branch_id' => 'nullable|integer', 'department_id' => 'nullable|integer'])));

        return back();
    }

    public function search(Request $request, DataScope $scope, Access $access): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $user = $request->user();
        $like = '%'.addcslashes($q, '%_\\').'%';
        $out = $scope->employees($user)->where(fn ($w) => $w->where('employee_code', 'like', $like)->orWhereRaw("concat(first_name, ' ', coalesce(last_name, '')) like ?", [$like]))->limit(6)->get()
            ->map(fn (Employee $e) => ['type' => 'Employee', 'label' => $e->label(), 'link' => "/r/employees/$e->id"]);
        foreach (['tasks' => 'title', 'tickets' => 'subject', 'policies' => 'title', 'assets' => 'name', 'candidates' => 'first_name', 'kpi_templates' => 'name'] as $key => $column) {
            if ($access->mayList($user, $key)) {
                $out = $out->concat($access->query($user, $key)->where($column, 'like', $like)->limit(3)->get()->map(fn ($m) => ['type' => config("hrms_resources.$key.label"), 'label' => (string) $m->{$column}, 'link' => "/r/$key/$m->id"]));
            }
        }
        $pages = collect(config('hrms_resources'))->filter(fn ($d, $k) => stripos($d['label'], $q) !== false && $access->mayList($user, $k))->take(4)->map(fn ($d, $k) => ['type' => 'Go to', 'label' => $d['label'], 'link' => "/r/$k"])->values();

        return response()->json($out->concat($pages)->values());
    }

    public function notifications(Request $request): Response
    {
        return Inertia::render('Notifications', ['items' => HrmsNotification::query()->where('user_id', $request->user()->id)->latest('id')->paginate(30)]);
    }

    public function readNotification(Request $request, ?int $id = null): RedirectResponse
    {
        HrmsNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->when($id, fn ($q) => $q->whereKey($id))->update(['read_at' => now()]);

        return back();
    }

    public function orgChart(Request $request): Response
    {
        $people = Employee::query()->working()->with(['designation:id,name', 'department:id,name', 'branch:id,name'])->when(! app(DataScope::class)->seesEveryone($request->user()), fn ($q) => $q->where('company_id', $request->user()->employee?->company_id))->orderBy('hierarchy_level')->orderBy('first_name')->get()
            ->map(fn ($e) => ['id' => $e->id, 'parent' => $e->reporting_manager_id, 'name' => $e->full_name, 'title' => $e->designation?->name, 'department' => $e->department?->name, 'branch' => $e->branch?->name, 'level' => $e->hierarchy_level]);

        return Inertia::render('OrgChart', ['people' => $people]);
    }

    public function policy(Request $request, Access $access, int $id): Response
    {
        $policy = $access->find($request->user(), 'policies', $id);
        $ack = DB::table('policy_acknowledgements')->where(['policy_id' => $id, 'employee_id' => $request->user()->employee_id])->value('acknowledged_at');

        return Inertia::render('Policy', ['policy' => $policy->only(['id', 'code', 'title', 'version', 'content', 'effective_from', 'is_mandatory']), 'acknowledged' => $ack,
            'report' => $request->user()->allows('policies.edit') ? ['accepted' => DB::table('policy_acknowledgements')->where('policy_id', $id)->count(), 'audience' => count(app(DomainHooks::class)->audience($policy))] : null]);
    }

    public function acknowledgePolicy(Request $request, Access $access, int $id): RedirectResponse
    {
        $access->find($request->user(), 'policies', $id);
        abort_unless($request->user()->employee_id, 403);
        DB::table('policy_acknowledgements')->insertOrIgnore(['policy_id' => $id, 'employee_id' => $request->user()->employee_id, 'acknowledged_at' => now(), 'ip_address' => $request->ip(), 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Thank you. Your acknowledgement is recorded.');
    }

    public function survey(Request $request, Access $access, int $id): Response
    {
        $survey = $access->find($request->user(), 'surveys', $id);
        $results = null;
        if ($request->user()->allows('engagement.export')) {
            $answers = DB::table('survey_responses')->where('survey_id', $id)->pluck('answers')->map(fn ($a) => json_decode($a, true));
            // Anonymous surveys show results only once at least five people have answered.
            $results = $survey->is_anonymous && $answers->count() < 5 ? ['count' => $answers->count(), 'hidden' => true] : ['count' => $answers->count(), 'questions' => $survey->questions->map(fn ($q) => ['question' => $q->question, 'answers' => $answers->pluck((string) $q->id)->filter()->countBy()])];
        }

        return Inertia::render('Survey', ['survey' => $survey->only(['id', 'title', 'description', 'is_anonymous', 'closes_on']), 'questions' => $survey->questions()->orderBy('sequence')->get(), 'answered' => DB::table('survey_responses')->where(['survey_id' => $id, 'respondent_hash' => $this->respondent($request, $id)])->exists(), 'results' => $results]);
    }

    public function answerSurvey(Request $request, Access $access, int $id): RedirectResponse
    {
        $survey = $access->find($request->user(), 'surveys', $id);
        abort_unless($survey->status === 'open' && $survey->closes_on->toDateString() >= Clock::today(), 422, 'This survey is closed.');
        $answers = $request->validate(['answers' => 'required|array', 'answers.*' => 'nullable|string|max:2000'])['answers'];
        DB::table('survey_responses')->insertOrIgnore(['survey_id' => $id, 'respondent_hash' => $this->respondent($request, $id), 'employee_id' => $survey->is_anonymous ? null : $request->user()->employee_id, 'answers' => json_encode($answers), 'created_at' => now()->startOfDay(), 'updated_at' => now()->startOfDay()]);

        return back()->with('success', 'Thank you for your response.');
    }

    /** One response per person without storing who it was. */
    private function respondent(Request $request, int $id): string
    {
        return hash_hmac('sha256', "survey|$id|".$request->user()->id, config('app.key'));
    }
}
