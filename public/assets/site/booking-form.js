/**
 * Live calendar preview for the booking form.
 *
 * Mounts onto #gs-cal-preview (rendered by includes via _booking_form.php).
 * Reads the booking's date + time-slot inputs, converts the chosen wall-clock
 * time in the business timezone into a canonical UTC instant, and renders
 * the start/end in whichever timezone the user is previewing in.
 *
 * The computed UTC ISO strings are mirrored into hidden form fields so the
 * server can verify that the preview the user saw matches what the .ics
 * generator will emit (see includes/ics.php :: ics_validate_preview).
 */
(function () {
  var root = document.getElementById('gs-cal-preview');
  if (!root) return;

  var body       = document.getElementById('gs-cal-preview-body');
  var tzSel      = document.getElementById('gs-cal-tz');
  var businessTz = root.getAttribute('data-business-tz') || 'Europe/London';

  var form      = root.closest('form');
  var dateInput = form.querySelector('input[name="preferred_date"]');
  var timeInput = form.querySelector('select[name="preferred_time"]');

  function deviceTz() {
    try { return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; }
    catch (e) { return 'UTC'; }
  }

  // Build a UTC Date that represents the given wall-clock time in `tz`.
  // Uses Intl to find the timezone offset for that wall-clock instant
  // (handles DST transitions correctly).
  function zonedWallClockToUTC(y, m, d, hh, mm, tz) {
    var guess = Date.UTC(y, m - 1, d, hh, mm, 0);
    var dtf = new Intl.DateTimeFormat('en-US', {
      timeZone: tz, hour12: false,
      year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', second: '2-digit',
    });
    var parts = {};
    dtf.formatToParts(new Date(guess)).forEach(function (p) { parts[p.type] = p.value; });
    var asUTC = Date.UTC(
      +parts.year, +parts.month - 1, +parts.day,
      +parts.hour % 24, +parts.minute, +parts.second
    );
    var offset = asUTC - guess; // ms the zone is ahead of UTC at that wall time
    return new Date(guess - offset);
  }

  function fmt(date, tz) {
    return new Intl.DateTimeFormat(undefined, {
      timeZone: tz,
      weekday: 'short', day: 'numeric', month: 'short', year: 'numeric',
      hour: '2-digit', minute: '2-digit', timeZoneName: 'short',
    }).format(date);
  }

  // Parse a slot like "09:00 – 11:00" (en dash or hyphen) into
  // [[startH, startM], [endH, endM]] or null if unparseable.
  function splitSlot(s) {
    if (!s) return null;
    var m = s.split(/\s*[\u2013\-]\s*/);
    if (m.length < 2) return null;
    var a = m[0].split(':'), b = m[1].split(':');
    if (a.length < 2 || b.length < 2) return null;
    return [[+a[0], +a[1]], [+b[0], +b[1]]];
  }

  function escapeHTML(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' })[c];
    });
  }

  function render() {
    var date = dateInput && dateInput.value;
    var time = timeInput && timeInput.value;

    var tzInput    = document.getElementById('gs-cal-preview-tz-input');
    var startInput = document.getElementById('gs-cal-preview-start-input');
    var endInput   = document.getElementById('gs-cal-preview-end-input');

    // Reset the hidden mirror inputs on every render.
    if (tzInput)    tzInput.value    = '';
    if (startInput) startInput.value = '';
    if (endInput)   endInput.value   = '';

    if (!date || !time) {
      body.textContent = 'Pick a date and time slot above to see the preview.';
      return;
    }

    var ymd  = date.split('-');
    var slot = splitSlot(time);
    if (ymd.length !== 3 || !slot) {
      body.textContent = 'Pick a date and time slot above to see the preview.';
      return;
    }

    var y = +ymd[0], mo = +ymd[1], d = +ymd[2];
    var startUTC = zonedWallClockToUTC(y, mo, d, slot[0][0], slot[0][1], businessTz);
    var endUTC   = zonedWallClockToUTC(y, mo, d, slot[1][0], slot[1][1], businessTz);

    var viewTz    = tzSel.value === '__device__' ? deviceTz() : tzSel.value;
    var durMin    = Math.round((endUTC - startUTC) / 60000);
    var sameAsBiz = viewTz === businessTz;

    // Mirror the canonical UTC instants into hidden inputs so the server
    // can verify the preview matches what the .ics generator will emit.
    if (tzInput)    tzInput.value    = tzSel.value;
    if (startInput) startInput.value = startUTC.toISOString().replace(/\.\d{3}Z$/, 'Z');
    if (endInput)   endInput.value   = endUTC.toISOString().replace(/\.\d{3}Z$/, 'Z');

    body.innerHTML =
      '<div class="grid gap-3 sm:grid-cols-2">' +
        '<div class="rounded-lg border bg-background p-3">' +
          '<div class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">Start</div>' +
          '<div class="mt-1 font-medium text-foreground">' + escapeHTML(fmt(startUTC, viewTz)) + '</div>' +
        '</div>' +
        '<div class="rounded-lg border bg-background p-3">' +
          '<div class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">End</div>' +
          '<div class="mt-1 font-medium text-foreground">' + escapeHTML(fmt(endUTC, viewTz)) + '</div>' +
        '</div>' +
      '</div>' +
      '<p class="mt-3 text-xs text-muted-foreground">' +
        'Duration: ' + durMin + ' minutes · Viewing in <strong>' + escapeHTML(viewTz) + '</strong>' +
        (sameAsBiz ? '' : ' · Business time: <strong>' + escapeHTML(businessTz) + '</strong>') +
      '</p>';
  }

  [dateInput, timeInput, tzSel].forEach(function (el) {
    if (el) el.addEventListener('change', render);
  });

  render();
})();