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
  .num { text-align: right; }
</style>
</head>
<body>
@php
  $zoneLabel = match($trip->delivery_type?->value) {
      'F' => 'Freezer room',
      'C' => 'Chill room',
      default => 'Dry warehouse',
  };
  $lines = $trip->stops->flatMap(fn ($s) => $s->jobs->flatMap(fn ($j) => $j->typeLines()));
  $totals = $lines->groupBy('product_id')->map(function ($group) {
      $first = $group->first();
      return [
          'item_code' => $first->product?->item_code,
          'name' => $first->product?->name,
          'unit' => $first->unit,
          'qty' => $group->sum(fn ($l) => (float) $l->qty),
          'cartons' => $group->sum(fn ($l) => (float) $l->cartons),
      ];
  })->sortBy('item_code');
@endphp

  <h1>Pick List — {{ $trip->trip_no }} ({{ $zoneLabel }})</h1>
  <table class="meta">
    <tr>
      <td><strong>Date:</strong> {{ $trip->trip_date?->format('Y-m-d') }}</td>
      <td><strong>Type:</strong> {{ $trip->delivery_type?->label() }} ({{ $trip->delivery_type?->value }})</td>
      <td><strong>Truck:</strong> {{ $trip->truck?->plate_no }}</td>
      <td><strong>Driver:</strong> {{ $trip->driver?->name ?? $trip->driver?->user?->name }}</td>
    </tr>
  </table>

  <h2>Totals to pick</h2>
  <table>
    <thead>
      <tr>
        <th style="width:120px">Item Code</th>
        <th>Item Name</th>
        <th style="width:70px">Unit</th>
        <th class="num" style="width:90px">Qty</th>
        <th class="num" style="width:90px">Cartons</th>
        <th style="width:70px">Picked</th>
      </tr>
    </thead>
    <tbody>
    @foreach ($totals as $total)
      <tr>
        <td>{{ $total['item_code'] }}</td>
        <td>{{ $total['name'] }}</td>
        <td>{{ $total['unit'] }}</td>
        <td class="num">{{ rtrim(rtrim(number_format($total['qty'], 3), '0'), '.') }}</td>
        <td class="num">{{ rtrim(rtrim(number_format($total['cartons'], 3), '0'), '.') }}</td>
        <td></td>
      </tr>
    @endforeach
    </tbody>
  </table>

  <h2>By stop</h2>
  <table>
    <thead>
      <tr>
        <th style="width:28px">#</th>
        <th>Customer</th>
        <th>Invoice</th>
        <th>Items</th>
        <th style="width:60px">Picked</th>
      </tr>
    </thead>
    <tbody>
    @foreach ($trip->stops as $stop)
      @foreach ($stop->jobs as $job)
      <tr>
        <td>{{ $stop->stop_sequence }}</td>
        <td>{{ $stop->customer?->name }}</td>
        <td>{{ $job->invoice?->invoice_no }}</td>
        <td>
          @foreach ($job->typeLines() as $line)
            {{ $line->product?->item_code }} × {{ rtrim(rtrim(number_format((float) $line->qty, 3), '0'), '.') }} {{ $line->unit }}<br>
          @endforeach
        </td>
        <td></td>
      </tr>
      @endforeach
    @endforeach
    </tbody>
  </table>
  <p class="small">Printed {{ now()->format('Y-m-d H:i') }} · CKB IDMS</p>
</body>
</html>
