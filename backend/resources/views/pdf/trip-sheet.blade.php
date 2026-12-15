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
</style>
</head>
<body>
  <h1>Trip Sheet — {{ $trip->trip_no }}</h1>
  <table class="meta">
    <tr>
      <td><strong>Date:</strong> {{ $trip->trip_date?->format('Y-m-d') }}</td>
      <td><strong>Type:</strong> {{ $trip->delivery_type?->label() }} ({{ $trip->delivery_type?->value }})</td>
      <td><strong>Truck:</strong> {{ $trip->truck?->plate_no }} ({{ $trip->truck?->truck_type?->value }})</td>
      <td><strong>Driver:</strong> {{ $trip->driver?->name ?? $trip->driver?->user?->name }}</td>
    </tr>
    <tr>
      <td><strong>Planned cartons:</strong> {{ rtrim(rtrim(number_format((float) $trip->planned_cartons, 3), '0'), '.') }}</td>
      <td><strong>Planned kg:</strong> {{ rtrim(rtrim(number_format((float) $trip->planned_kg, 3), '0'), '.') }}</td>
      <td><strong>Stops:</strong> {{ $trip->stops->count() }}</td>
      <td><strong>Status:</strong> {{ $trip->status?->value }}</td>
    </tr>
  </table>

  <h2>Stops (delivery order)</h2>
  <table>
    <thead>
      <tr>
        <th style="width:28px">#</th>
        <th>Customer</th>
        <th>Address / Zone</th>
        <th>Receiving window</th>
        <th>Phone</th>
        <th>Invoices (cartons)</th>
        <th style="width:90px">Received (sign)</th>
      </tr>
    </thead>
    <tbody>
    @foreach ($trip->stops as $stop)
      <tr>
        <td>{{ $stop->stop_sequence }}</td>
        <td>
          <strong>{{ $stop->customer?->name }}</strong><br>
          <span class="small">{{ $stop->customer?->customer_code }}</span>
        </td>
        <td>
          {{ $stop->address?->address_text }}<br>
          <span class="small">{{ $stop->address?->zone?->name }}</span>
        </td>
        <td>{{ $stop->address?->receiving_start }} – {{ $stop->address?->receiving_end }}</td>
        <td>{{ $stop->customer?->phone }}</td>
        <td>
          @foreach ($stop->jobs as $job)
            {{ $job->invoice?->invoice_no }} ({{ rtrim(rtrim(number_format((float) $job->total_cartons, 3), '0'), '.') }})<br>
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
