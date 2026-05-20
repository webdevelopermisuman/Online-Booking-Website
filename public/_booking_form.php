<?php
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/services.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ics.php';
$user = current_user(); // may be null
$catalog = services_catalog();
$indoor  = array_values(array_filter($catalog, fn($s)=>$s['category']==='indoor'));
$outdoor = array_values(array_filter($catalog, fn($s)=>$s['category']==='outdoor'));

$flash = flash();
$business_tz = ics_cfg()['business_tz'] ?? 'Europe/London';
// Curated list of common IANA zones for the preview dropdown. Customers can
// still type their own zone via the "Other" option.
$preview_zones = [
  'Europe/London','Europe/Dublin','Europe/Paris','Europe/Berlin','Europe/Madrid',
  'Europe/Rome','Europe/Amsterdam','Europe/Lisbon','Europe/Athens','Europe/Istanbul',
  'America/New_York','America/Chicago','America/Denver','America/Los_Angeles',
  'America/Toronto','America/Sao_Paulo','America/Mexico_City',
  'Asia/Dubai','Asia/Kolkata','Asia/Singapore','Asia/Hong_Kong','Asia/Tokyo',
  'Australia/Sydney','Pacific/Auckland','UTC',
];
if (!in_array($business_tz, $preview_zones, true)) array_unshift($preview_zones, $business_tz);
?>
<form method="post" action="/book.php" noValidate class="space-y-8 rounded-3xl border bg-card p-4 shadow-sm sm:p-6 md:space-y-10 md:p-10">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="preview_tz"        id="gs-cal-preview-tz-input"    value="">
  <input type="hidden" name="preview_start_iso" id="gs-cal-preview-start-input" value="">
  <input type="hidden" name="preview_end_iso"   id="gs-cal-preview-end-input"   value="">

  <?php if ($flash): ?>
    <div class="rounded-xl border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive"><?= e($flash) ?></div>
  <?php endif; ?>

  <section class="space-y-5">
    <header>
      <h3 class="font-display text-xl font-semibold">1. Choose your services</h3>
      <p class="text-sm text-muted-foreground">Pick everything you need — bundle indoor and outdoor jobs in one visit.</p>
    </header>

    <?php foreach ([['Indoor &amp; household', $indoor], ['Outdoor &amp; garden', $outdoor]] as [$title, $list]): ?>
      <div class="space-y-3">
        <div class="flex items-center gap-2 text-sm font-semibold text-primary"><?= $title ?></div>
        <div class="grid gap-2 sm:grid-cols-2">
          <?php foreach ($list as $s): $sid = $s['id']; ?>
            <label class="rounded-2xl border p-3 transition border-border bg-background hover:border-primary/40 flex items-start gap-3 cursor-pointer">
              <input type="checkbox" name="service[]" value="<?= e($sid) ?>" class="mt-1 h-4 w-4 accent-primary">
              <span class="text-sm font-medium"><?= e($s['label']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>

    <details class="rounded-xl border bg-background p-3 text-sm">
      <summary class="cursor-pointer font-medium">Add frequency &amp; details for selected services</summary>
      <div class="mt-3 space-y-4">
        <?php foreach ($catalog as $s): $sid = $s['id']; ?>
          <div class="rounded-lg border p-3">
            <div class="text-sm font-semibold"><?= e($s['label']) ?></div>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
              <?php if (!empty($s['frequency'])): ?>
                <label class="block text-xs text-muted-foreground">Frequency
                  <select name="frequency[<?= e($sid) ?>]" class="mt-1 block w-full rounded-md border border-input bg-background px-2 py-1 text-sm">
                    <?php foreach (FREQUENCIES as $fk=>$fl): ?>
                      <option value="<?= e($fk) ?>"><?= e($fl) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
              <?php endif; ?>
              <?php foreach (($s['addons'] ?? []) as $a): ?>
                <label class="block text-xs text-muted-foreground"><?= e($a['label']) ?>
                  <?php if ($a['type']==='select'): ?>
                    <select name="addons[<?= e($sid) ?>][<?= e($a['id']) ?>]" class="mt-1 block w-full rounded-md border border-input bg-background px-2 py-1 text-sm">
                      <option value="">— select —</option>
                      <?php foreach ($a['options'] as $o): ?>
                        <option value="<?= e($o['value']) ?>"><?= e($o['label']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  <?php elseif ($a['type']==='number'): ?>
                    <input type="number" name="addons[<?= e($sid) ?>][<?= e($a['id']) ?>]"
                      min="<?= e($a['min'] ?? 0) ?>" max="<?= e($a['max'] ?? 9999) ?>"
                      class="mt-1 block w-full rounded-md border border-input bg-background px-2 py-1 text-sm">
                  <?php else: ?>
                    <input type="text" name="addons[<?= e($sid) ?>][<?= e($a['id']) ?>]"
                      class="mt-1 block w-full rounded-md border border-input bg-background px-2 py-1 text-sm">
                  <?php endif; ?>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </details>
  </section>

  <section class="space-y-4">
    <header>
      <h3 class="font-display text-xl font-semibold">2. When?</h3>
      <p class="text-sm text-muted-foreground">Mon–Sat, within the next 6 months.</p>
    </header>
    <div class="grid gap-3 sm:grid-cols-2">
      <label class="block text-sm">Preferred date
        <input type="date" name="preferred_date" required
          min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+6 months')) ?>"
          class="mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm">
      </label>
      <label class="block text-sm">Preferred time
        <select name="preferred_time" required
          class="mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm">
          <option value="">— select —</option>
          <?php foreach (ALLOWED_TIMES as $t): ?><option><?= e($t) ?></option><?php endforeach; ?>
        </select>
      </label>
    </div>

    <div
      id="gs-cal-preview"
      class="mt-2 rounded-2xl border border-dashed bg-brand-soft/30 p-4 text-sm"
      data-business-tz="<?= e($business_tz) ?>"
      aria-live="polite"
    >
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <div class="font-semibold text-primary">Calendar preview</div>
          <p class="text-xs text-muted-foreground">
            Confirm the start/end in your timezone before we generate the calendar invite (.ics).
            Appointments are scheduled in <strong><?= e($business_tz) ?></strong> (business time).
          </p>
        </div>
        <label class="block text-xs text-muted-foreground">
          Show times in
          <select id="gs-cal-tz"
            class="mt-1 block rounded-md border border-input bg-background px-2 py-1 text-sm">
            <?php foreach ($preview_zones as $tz): ?>
              <option value="<?= e($tz) ?>" <?= $tz === $business_tz ? 'selected' : '' ?>><?= e($tz) ?></option>
            <?php endforeach; ?>
            <option value="__device__">My device timezone</option>
          </select>
        </label>
      </div>
      <div id="gs-cal-preview-body" class="mt-3 text-sm text-muted-foreground">
        Pick a date and time slot above to see the preview.
      </div>
    </div>
  </section>

  <section class="space-y-4">
    <header>
      <h3 class="font-display text-xl font-semibold">3. Contact &amp; address</h3>
    </header>
    <div class="grid gap-3 sm:grid-cols-2">
      <label class="block text-sm">Full name
        <input name="contact_name" required value="<?= e($user['full_name'] ?? '') ?>"
          class="mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm">
      </label>
      <label class="block text-sm">Email
        <input type="email" name="contact_email" required value="<?= e($user['email'] ?? '') ?>"
          class="mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm">
      </label>
      <label class="block text-sm">Phone
        <input name="contact_phone" required value="<?= e($user['phone'] ?? '') ?>"
          class="mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm">
      </label>
      <label class="block text-sm">Address
        <input name="address" required
          class="mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm">
      </label>
    </div>
    <label class="block text-sm">Anything else?
      <textarea name="additional_notes" rows="3"
        class="mt-1 block w-full rounded-md border border-input bg-background px-3 py-2 text-sm"></textarea>
    </label>
  </section>

  <button type="submit"
    class="bg-cta text-cta-foreground hover:bg-cta/90 inline-flex h-11 w-full items-center justify-center rounded-md px-6 text-sm font-semibold shadow-md transition-colors">
    <?= $user ? 'Submit booking' : 'Continue — sign in to confirm' ?>
  </button>
  <?php if (!$user): ?>
    <p class="text-center text-xs text-muted-foreground">You'll be asked to sign in or create an account before the booking is saved.</p>
  <?php endif; ?>
</form>

<script src="/assets/site/booking-form.js" defer></script>
