<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Boarding Pass {{ $pass['dpt_icao'] }} &rarr; {{ $pass['arr_icao'] }} | {{ $pass['airline_name'] }}</title>
  <meta property="og:title" content="Boarding Pass: {{ $pass['airline_name'] }} {{ $pass['flight_number'] }} ({{ $pass['dpt_icao'] }} &rarr; {{ $pass['arr_icao'] }})">
  <meta property="og:description" content="Passenger: {{ $pass['passenger_name'] }} | Gate {{ $pass['gate'] }} | Seat {{ $pass['seat'] }} | {{ $pass['cabin_label'] }} | PNR {{ $pass['pnr'] }}">
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 24px 14px;
      background: #0f172a;
      color: #0f172a;
      font-family: "Courier New", Courier, ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
      display: flex;
      flex-direction: column;
      align-items: center;
      min-height: 100vh;
    }
    .toolbar {
      max-width: 820px;
      width: 100%;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      margin-bottom: 14px;
    }
    .tb-btn {
      background: #1e293b;
      color: #f8fafc;
      border: 1px solid #475569;
      border-radius: 6px;
      padding: 7px 12px;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      text-decoration: none;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    .tb-btn:hover { background: #334155; }
    .tb-btn-primary { background: #0284c7; border-color: #0284c7; }
    .tb-btn-primary:hover { background: #0369a1; }
    .sys-warn {
      max-width: 820px;
      width: 100%;
      background: #fef3c7;
      border: 1px solid #f59e0b;
      border-left: 5px solid #d97706;
      color: #78350f;
      border-radius: 6px;
      padding: 10px 14px;
      margin-bottom: 14px;
      font-size: 13px;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    .thermal-ticket {
      max-width: 820px;
      width: 100%;
      background: #fdfcf7;
      border: 1px solid #cbd5e1;
      border-radius: 10px;
      box-shadow: 0 22px 50px rgba(0, 0, 0, 0.45);
      display: flex;
      flex-wrap: nowrap;
      overflow: hidden;
      position: relative;
    }
    .thermal-main {
      flex: 1 1 68%;
      padding: 18px 22px;
      position: relative;
    }
    .thermal-stub {
      flex: 0 0 32%;
      border-left: 2px dashed #64748b;
      padding: 18px 16px;
      background: #f8f6ee;
      position: relative;
    }
    .thermal-stub::before, .thermal-stub::after {
      content: "";
      position: absolute;
      left: -11px;
      width: 20px;
      height: 20px;
      border-radius: 50%;
      background: #0f172a;
    }
    .thermal-stub::before { top: -10px; }
    .thermal-stub::after  { bottom: -10px; }
    .thermal-header {
      border-bottom: 2px solid #0f172a;
      padding-bottom: 8px;
      margin-bottom: 12px;
      display: flex;
      justify-content: space-between;
      align-items: baseline;
      gap: 8px;
    }
    .carrier-title {
      font-size: 20px;
      font-weight: 900;
      letter-spacing: 1px;
      text-transform: uppercase;
    }
    .carrier-sub {
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.8px;
    }
    .route-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin: 10px 0 14px 0;
      padding: 8px 0;
      border-top: 1px dotted #94a3b8;
      border-bottom: 1px dotted #94a3b8;
    }
    .apt-code { font-size: 34px; font-weight: 900; letter-spacing: 2px; line-height: 1; }
    .apt-name { font-size: 10px; color: #475569; max-width: 170px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 2px; }
    .grid-4 {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 8px;
      margin-bottom: 12px;
    }
    .lbl { font-size: 10px; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; }
    .val { font-size: 16px; font-weight: 900; color: #0f172a; }
    .barcode-dock {
      background: #ffffff;
      border: 1px solid #cbd5e1;
      padding: 8px 10px;
      border-radius: 4px;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      min-height: 76px;
    }
    .bcbp-raw {
      font-size: 9px;
      color: #64748b;
      margin-top: 4px;
      word-break: break-all;
      text-align: center;
    }
    @media (max-width: 700px) {
      .thermal-ticket { flex-direction: column; }
      .thermal-stub { border-left: none; border-top: 2px dashed #64748b; }
      .thermal-stub::before, .thermal-stub::after { display: none; }
    }
    @media print {
      body { background: #ffffff; padding: 0; }
      .no-print { display: none !important; }
      .thermal-ticket { box-shadow: none; border: 1px solid #000; }
      .thermal-stub::before, .thermal-stub::after { background: #ffffff; border: 1px solid #000; }
    }
  </style>
</head>
<body>
  @php $tpl = $pass['template'] ?? []; $inSys = !empty($tpl['in_system']); @endphp

  <div class="toolbar no-print">
    <div style="display:flex;gap:6px;flex-wrap:wrap;">
      <button type="button" class="tb-btn tb-btn-primary" onclick="rrSwitchThermalBarcode('pdf417')">PDF417 (Thermal Kiosk)</button>
      <button type="button" class="tb-btn" onclick="rrSwitchThermalBarcode('azteccode')">Aztec (Mobile BCBP)</button>
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap;">
      <button type="button" class="tb-btn" id="rr_copy_pass_url" onclick="rrCopyPassUrl()">Copy Public Share Link</button>
      <button type="button" class="tb-btn" onclick="window.print()">Print / Save PDF</button>
    </div>
  </div>

  @if(!$inSys)
    <div class="sys-warn" role="alert">
      <strong>&#9888; {{ $tpl['template_error'] ?? 'Using standard name-only boarding pass. Contact your VA administrator for custom branding.' }}</strong>
    </div>
  @endif

  <div class="thermal-ticket" role="region" aria-label="Thermal Boarding Pass">
    <div class="thermal-main">
      @if($inSys)
        <div style="height:6px;background:{{ $tpl['primary_hex'] ?? '#0f172a' }};border-bottom:2px solid {{ $tpl['accent_hex'] ?? '#0284c7' }};margin:-18px -22px 14px -22px;"></div>
      @endif

      <div class="thermal-header">
        <div>
          <div class="carrier-title">{{ $pass['airline_name'] }}</div>
          <div class="carrier-sub">
            @if($inSys)
              BOARDING PASS &bull; {{ $pass['cabin_label'] }} @if(!empty($tpl['alliance'])) &bull; {{ $tpl['alliance'] }} @endif
            @else
              BOARDING PASS &bull; {{ $pass['cabin_label'] }} (NAME-ONLY FALLBACK)
            @endif
          </div>
        </div>
        <div style="text-align:right;">
          <div class="lbl">PNR / CONFIRMATION</div>
          <div class="val">{{ $pass['pnr'] }}</div>
        </div>
      </div>

      <div style="display:flex;justify-content:space-between;gap:12px;margin-bottom:8px;flex-wrap:wrap;">
        <div>
          <div class="lbl">PASSENGER / CREW NAME</div>
          <div class="val" style="font-size:18px;">{{ strtoupper($pass['passenger_name']) }}</div>
        </div>
        <div style="text-align:right;">
          <div class="lbl">FLIGHT</div>
          <div class="val">{{ $inSys ? ($pass['airline_iata'] . ' ' . $pass['flight_number']) : $pass['flight_number'] }}</div>
        </div>
      </div>

      <div class="route-row">
        <div>
          <div class="lbl">FROM</div>
          <div class="apt-code">{{ $pass['dpt_icao'] }}</div>
          <div class="apt-name">{{ $pass['dpt_name'] ?: 'DEPARTURE' }}</div>
        </div>
        <div style="text-align:center;">
          <div style="font-size:24px;font-weight:900;">&#9992;</div>
          <div class="lbl">{{ $pass['aircraft_type'] }}</div>
        </div>
        <div style="text-align:right;">
          <div class="lbl">TO</div>
          <div class="apt-code">{{ $pass['arr_icao'] }}</div>
          <div class="apt-name">{{ $pass['arr_name'] ?: 'ARRIVAL' }}</div>
        </div>
      </div>

      <div class="grid-4">
        <div><div class="lbl">DATE</div><div class="val" style="font-size:13px;">{{ $pass['departure_date'] }}</div></div>
        <div><div class="lbl">BOARDING</div><div class="val">{{ $pass['boarding_time'] }}</div></div>
        <div><div class="lbl">GATE</div><div class="val">{{ $pass['gate'] }}</div></div>
        <div><div class="lbl">SEAT / GRP</div><div class="val">{{ $pass['seat'] }} <span style="font-size:11px;">({{ $pass['boarding_group'] }})</span></div></div>
      </div>

      <div class="barcode-dock">
        <div id="rr_thermal_barcode" aria-label="IATA Resolution 792 Boarding Pass Barcode"></div>
        <div class="bcbp-raw">IATA BCBP &bull; SEQ {{ $pass['seq_number'] }} &bull; {{ $pass['pass_code'] }}</div>
      </div>
    </div>

    <div class="thermal-stub">
      @if($inSys)
        <div style="height:6px;background:{{ $tpl['primary_hex'] ?? '#0f172a' }};border-bottom:2px solid {{ $tpl['accent_hex'] ?? '#0284c7' }};margin:-18px -16px 14px -16px;"></div>
      @endif
      <div style="font-weight:900;font-size:14px;text-transform:uppercase;border-bottom:2px solid #0f172a;padding-bottom:6px;margin-bottom:10px;">
        {{ $pass['airline_name'] }}
      </div>
      <div style="margin-bottom:8px;">
        <div class="lbl">NAME</div>
        <div class="val" style="font-size:13px;">{{ strtoupper($pass['passenger_name']) }}</div>
      </div>
      <div style="margin-bottom:8px;">
        <div class="lbl">ROUTE</div>
        <div class="val" style="font-size:18px;">{{ $pass['dpt_icao'] }} &rarr; {{ $pass['arr_icao'] }}</div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:10px;">
        <div><div class="lbl">FLIGHT</div><div class="val" style="font-size:14px;">{{ $pass['flight_number'] }}</div></div>
        <div><div class="lbl">GATE</div><div class="val" style="font-size:14px;">{{ $pass['gate'] }}</div></div>
        <div><div class="lbl">SEAT</div><div class="val" style="font-size:16px;">{{ $pass['seat'] }}</div></div>
        <div><div class="lbl">GROUP</div><div class="val" style="font-size:14px;">{{ $pass['boarding_group'] }}</div></div>
        <div><div class="lbl">SEQ</div><div class="val" style="font-size:13px;">{{ $pass['seq_number'] }}</div></div>
        <div><div class="lbl">PNR</div><div class="val" style="font-size:13px;">{{ $pass['pnr'] }}</div></div>
      </div>
      <div style="border-top:1px dotted #94a3b8;padding-top:8px;font-size:10px;color:#475569;">
        FLIGHT SIMULATION TICKET ONLY.<br>NOT VALID FOR REAL-WORLD TRAVEL.<br>ISSUED BY AFTERBURNER DISPATCH.
      </div>
    </div>
  </div>

  <script src="{{ route('afterburner.assets.js', ['file' => 'ab-security.min.js']) }}?v=5.0.0-beta.17.5" integrity="sha384-kEWICKwGV1T549ay1fuZ5dsnUnbWoOOvCgNyyGIJEtLXZl/Nqri+6AvkiOi4qZwb" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
  <script src="https://cdn.jsdelivr.net/npm/bwip-js@4.11.4/dist/bwip-js-min.js" crossorigin="anonymous" referrerpolicy="no-referrer"@if(env('AB_BWIP_SRI')) integrity="{{ env('AB_BWIP_SRI') }}"@endif></script>
  <script>
    var rrBcbpText = @json($pass['bcbp_string']);
    var rrPublicUrl = @json($pass['public_url']);
    function rrSwitchThermalBarcode(bcid) {
      var el = document.getElementById('rr_thermal_barcode');
      if (!el || !window.bwipjs) return;
      try {
        var opts = { bcid: bcid, text: rrBcbpText, barcolor: '0f172a', backgroundcolor: 'ffffff', padding: 3 };
        if (bcid === 'pdf417') { opts.scale = 2; opts.height = 12; } else { opts.scale = 3; }
        var rawSvg = window.bwipjs.toSVG(opts); el.innerHTML = window.abSafeSvg ? window.abSafeSvg(rawSvg) : rawSvg;
        var svg = el.querySelector('svg');
        if (svg) { svg.style.maxWidth = '100%'; svg.style.height = (bcid === 'pdf417' ? '58px' : '118px'); }
      } catch (e) {
        el.textContent = rrBcbpText;
      }
    }
    function rrCopyPassUrl() {
      var btn = document.getElementById('rr_copy_pass_url');
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(rrPublicUrl).then(function() {
          if (btn) { btn.textContent = 'Copied Share Link!'; setTimeout(function(){ btn.textContent = 'Copy Public Share Link'; }, 1800); }
        });
      }
    }
    document.addEventListener('DOMContentLoaded', function() { rrSwitchThermalBarcode('pdf417'); });
  </script>
</body>
</html>
