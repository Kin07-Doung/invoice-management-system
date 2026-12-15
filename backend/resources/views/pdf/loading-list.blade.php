<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
  body { font-family: sans-serif; font-size: 12px; color: #111; }
  h1 { font-size: 18px; margin: 0 0 4px; }
  h2 { font-size: 13px; margin: 16px 0 6px; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #999; padding: 5px 6px; text-align: left; vertical-align: top; }
  th { background: #eee; }
  .meta td { border: none; padding: 2px 6px 2px 0; }
  .small { color: #555; font-size: 11px; }
  .load-order { font-size: 15px; font-weight: bold; text-align: center; }
</style>
</head>
<body>
  <h1>Loading List — {{ $trip->trip_no }}</h1>
  <p class="small">Load in this order: <strong>last stop first</strong>, so the first delivery stop is unloaded first.</p>
  <table class="meta">
    <tr>
      <td><strong>Date:</strong> {{ $trip->trip_date?->format('Y-m-d') }}</td>
      <td><strong>Truck:</strong> {{ $trip->truck?->plate_no }}</td>
      <td><strong>Driver:</strong> {{ $trip->driver?->name ?? $trip->driver?->user?->name }}</td>
    </tr>
  </table>

  <h2>Loading sequence (reverse stop order)</h2>
  <table>
    <thead>
      <tr>
        <th style="width:110px">Load #</th>
        <th style="width:60px">Stop #</th>
        <th>Customer</th>
        <th>Invoices / cartons</th>
        <th style="width:70px">Loaded</th>
      </tr>
    </thead>
    <tbody>
    @foreach ($trip->stops->reverse()->values() as $i => $stop)
      <tr>
        <td class="load-order">{{ $i + 1 }}</td>
        <td>{{ $stop->stop_sequence }}</td>
        <td><strong>{{ $stop->customer?->name }}</strong></td>
        <td>
          @foreach ($stop->jobs as $job)
            {{ $job->invoice?->invoice_no }} — {{ rtrim(rtrim(number_format((float) $job->total_cartons, 3), '0'), '.') }} cartons<br>
          @endforeach
        </td>
        <td></td>
      </tr>
    @endforeach
    </tbody>
  </table>
  <p class="small">Printed {{ now()->format('Y-m-d H:i') }} · CKB IDMS</p>
</body>
</html>
