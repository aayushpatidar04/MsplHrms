<!DOCTYPE html><html><head><meta charset="utf-8"><style>@page{margin:16mm}body{font-family:DejaVu Sans,sans-serif;font-size:9.5pt;color:#1b1b1b}h1{font-size:14pt;margin:0;color:#14507a}table{width:100%;border-collapse:collapse;margin-top:12px}td,th{padding:5px 7px;border:1px solid #ccd5dc;text-align:left}th{background:#eef3f7}.r{text-align:right}.net{font-size:12pt;font-weight:bold;background:#eef3f7}.half td{vertical-align:top;border:0;padding:0 4px 0 0;width:50%}</style></head><body>
@php($s = $slip->snapshot)
@php($m = fn ($v) => number_format((float) $v, 2))
<h1>{{ $slip->employee->company->legal_name ?: $slip->employee->company->name }}</h1>
<div>Payslip for {{ \Carbon\Carbon::parse($slip->payrollPeriod->month.'-01')->format('F Y') }}@if($slip->status === 'draft') (DRAFT - not approved)@endif</div>
<table><tr><th>Employee</th><td>{{ $s['name'] }} ({{ $s['employee_code'] }})</td><th>Designation</th><td>{{ $s['designation'] }}</td></tr><tr><th>Department</th><td>{{ $s['department'] }}</td><th>Branch</th><td>{{ $s['branch'] }}</td></tr><tr><th>Payable days</th><td>{{ $slip->payable_days }} of {{ $slip->days_in_month }}</td><th>Loss of pay</th><td>{{ $slip->lop_days }}</td></tr></table>
<table class="half"><tr>
@foreach(['earning' => ['Earnings', $slip->gross_earnings], 'deduction' => ['Deductions', $slip->total_deductions]] as $type => [$title, $total])
<td><table><tr><th>{{ $title }}</th><th class="r">Amount (₹)</th></tr>@foreach($lines->where('type', $type) as $l)<tr><td>{{ $l->name }}</td><td class="r">{{ $m($l->amount) }}</td></tr>@endforeach<tr><th>Total</th><th class="r">{{ $m($total) }}</th></tr></table></td>
@endforeach
</tr></table>
<table><tr class="net"><td>Net pay</td><td class="r">₹ {{ $m($slip->net_pay) }}</td></tr></table>
<table><tr><th colspan="2">Employer contributions (not part of net pay)</th></tr>@foreach($lines->where('type', 'employer') as $l)<tr><td>{{ $l->name }}</td><td class="r">{{ $m($l->amount) }}</td></tr>@endforeach<tr><th>Cost to company this month</th><th class="r">{{ $m($slip->ctc_month) }}</th></tr></table>
<p><small>Computer-generated; no signature needed.</small></p></body></html>
