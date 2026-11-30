<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Payslip {{ $reference }}</title>
<style>
  @page { margin: 28px 32px; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1B2A20; margin: 0; }
  .header { background: #0E7A3E; color: #fff; padding: 16px 18px; border-bottom: 4px solid #FF9933; }
  .header table { width: 100%; }
  .company { font-size: 16px; font-weight: bold; }
  .title { font-size: 20px; font-weight: bold; text-align: right; }
  .period { font-size: 11px; text-align: right; margin-top: 3px; }
  .sub { color: #CFE3D5; font-size: 10px; }
  .box { border: 1px solid #CFE3D5; border-radius: 6px; margin-top: 12px; }
  .box h3 { margin: 0; padding: 7px 10px; background: #EAF6EE; color: #075429; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; border-bottom: 1px solid #CFE3D5; }
  .grid { width: 100%; border-collapse: collapse; }
  .grid td { padding: 6px 10px; vertical-align: top; }
  .label { color: #5B6B60; font-size: 9.5px; text-transform: uppercase; }
  .value { font-size: 12px; font-weight: bold; }
  .money { width: 100%; border-collapse: collapse; }
  .money th { text-align: left; color: #5B6B60; font-size: 9.5px; text-transform: uppercase; padding: 6px 10px; border-bottom: 1px solid #CFE3D5; }
  .money td { padding: 7px 10px; border-bottom: 1px solid #EEF4F0; }
  .money .amt { text-align: right; font-family: 'DejaVu Sans Mono', monospace; }
  .total td { font-weight: bold; background: #F4FAF6; }
  .net { margin-top: 14px; background: #075429; color: #fff; border-radius: 6px; padding: 12px 16px; }
  .net table { width: 100%; }
  .net .label { color: #CFE3D5; }
  .net .figure { font-size: 22px; font-weight: bold; text-align: right; color: #FFD27F; }
  .foot { margin-top: 16px; color: #5B6B60; font-size: 9px; text-align: center; border-top: 1px solid #CFE3D5; padding-top: 6px; }
  .cols { width: 100%; border-collapse: collapse; }
  .cols > tbody > tr > td { width: 50%; vertical-align: top; padding: 0; }
  .cols > tbody > tr > td:first-child { padding-right: 6px; }
  .cols > tbody > tr > td:last-child { padding-left: 6px; }
</style>
</head>
<body>

<div class="header">
  <table>
    <tr>
      <td>
        <div class="company">{{ $company }}</div>
        <div class="sub">Salary slip</div>
      </td>
      <td>
        <div class="title">PAYSLIP</div>
        <div class="period">{{ $period }} &middot; {{ $reference }}</div>
      </td>
    </tr>
  </table>
</div>

<div class="box">
  <h3>Employee</h3>
  <table class="grid">
    <tr>
      <td style="width:25%"><div class="label">Name</div><div class="value">{{ $employee_name }}</div></td>
      <td style="width:25%"><div class="label">Employee code</div><div class="value">{{ $employee_code }}</div></td>
      <td style="width:25%"><div class="label">Designation</div><div class="value">{{ $designation }}</div></td>
      <td style="width:25%"><div class="label">Department</div><div class="value">{{ $department }}</div></td>
    </tr>
    <tr>
      <td><div class="label">Branch</div><div class="value">{{ $branch }}</div></td>
      <td><div class="label">Joined on</div><div class="value">{{ $joined_on }}</div></td>
      <td><div class="label">Pay period</div><div class="value">{{ $period }}</div></td>
      <td><div class="label">Run status</div><div class="value">{{ ucfirst($run_status) }}</div></td>
    </tr>
  </table>
</div>

<table class="cols" style="margin-top:12px">
  <tr>
    <td>
      <div class="box">
        <h3>Attendance</h3>
        <table class="grid">
          <tr><td>Rostered days</td><td style="text-align:right" class="value">{{ $rostered_days }}</td></tr>
          <tr><td>Present days</td><td style="text-align:right" class="value">{{ $present_days }}</td></tr>
          <tr><td>Paid leave days</td><td style="text-align:right" class="value">{{ $paid_leave_days }}</td></tr>
          <tr><td>Absent days</td><td style="text-align:right" class="value">{{ $absent_days }}</td></tr>
          <tr><td>Overtime (hh:mm)</td><td style="text-align:right" class="value">{{ sprintf('%02d:%02d', intdiv($overtime_minutes, 60), $overtime_minutes % 60) }}</td></tr>
        </table>
      </div>
    </td>
    <td>
      <div class="box">
        <h3>Basis</h3>
        <table class="grid">
          <tr><td>Monthly salary</td><td style="text-align:right" class="value">Rs {{ number_format($monthly_salary, 2) }}</td></tr>
          <tr><td>Payable days</td><td style="text-align:right" class="value">{{ $present_days + $paid_leave_days }} of {{ $rostered_days }}</td></tr>
          <tr><td colspan="2" style="color:#5B6B60; font-size:9.5px">Base pay = monthly salary x payable days / rostered days. Overtime is paid per hour of approved overtime.</td></tr>
        </table>
      </div>
    </td>
  </tr>
</table>

<div class="box" style="margin-top:12px">
  <h3>Earnings and deductions</h3>
  <table class="money">
    <thead>
      <tr><th>Item</th><th style="text-align:right">Amount (Rs)</th></tr>
    </thead>
    <tbody>
      <tr><td>Base pay</td><td class="amt">{{ number_format($base_pay, 2) }}</td></tr>
      <tr><td>Overtime pay</td><td class="amt">{{ number_format($overtime_pay, 2) }}</td></tr>
      <tr class="total"><td>Gross pay</td><td class="amt">{{ number_format($gross, 2) }}</td></tr>
      <tr><td>Advance recovery</td><td class="amt">- {{ number_format($advance_deduction, 2) }}</td></tr>
    </tbody>
  </table>
</div>

<div class="net">
  <table>
    <tr>
      <td><div class="label">Net pay</div><div class="value" style="font-size:12px">Paid to {{ $employee_name }} for {{ $period }}</div></td>
      <td class="figure">Rs {{ number_format($net, 2) }}</td>
    </tr>
  </table>
</div>

<div class="foot">
  Generated {{ $generated_at }} &middot; This is a computer-generated payslip and needs no signature.
</div>

</body>
</html>
