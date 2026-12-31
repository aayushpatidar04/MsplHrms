<!DOCTYPE html><html><head><meta charset="utf-8"><style>@page{margin:28mm 22mm}body{font-family:DejaVu Sans,sans-serif;font-size:11pt;line-height:1.55;color:#1b1b1b}.head{border-bottom:2px solid #14507a;padding-bottom:8px;margin-bottom:22px}.head b{font-size:15pt;color:#14507a}.meta{margin-bottom:18px}.foot{margin-top:56px}</style></head><body>
@php($company = $letter->employee?->company ?? \App\Models\Company::query()->first())
<div class="head"><b>{{ $company?->legal_name ?: $company?->name }}</b><br><small>{{ $company?->address }}</small></div>
<div class="meta">Ref: {{ $letter->letter_number }}<br>Date: {{ $letter->issued_on->format('d/m/Y') }}</div>
<p><strong>Subject: {{ $letter->subject }}</strong></p>
{!! nl2br(e($letter->body)) !!}
<div class="foot">For {{ $company?->legal_name ?: $company?->name }}<br><br><br>Authorised signatory</div>
</body></html>
