<?php
$potatoStage = (string) ($potatoStage ?? 'raw');
$potatoLabel = (string) ($potatoLabel ?? 'Kentang mentah');
$potatoNote = (string) ($potatoNote ?? '');
?>
<div class="d3-potato d3-potato--<?= esc($potatoStage, 'attr') ?>" role="img" aria-label="<?= esc($potatoLabel, 'attr') ?>">
  <svg viewBox="0 0 120 92" aria-hidden="true" focusable="false">
    <ellipse class="d3-potato__shadow" cx="60" cy="82" rx="34" ry="6"></ellipse>
    <path class="d3-potato__body" d="M28 48c-5-17 9-31 27-32 20-1 39 11 38 29-1 19-18 31-37 30C40 74 32 64 28 48Z"></path>
    <circle class="d3-potato__spot" cx="43" cy="36" r="3"></circle>
    <circle class="d3-potato__spot" cx="76" cy="30" r="2.4"></circle>
    <circle class="d3-potato__spot" cx="84" cy="55" r="3"></circle>
    <circle class="d3-potato__eye" cx="51" cy="49" r="3.2"></circle>
    <circle class="d3-potato__eye" cx="70" cy="49" r="3.2"></circle>
    <path class="d3-potato__mouth" d="M52 62c5 5 12 5 17 0"></path>
    <g class="d3-potato__bubbles">
      <circle cx="25" cy="66" r="4"></circle><circle cx="38" cy="76" r="3"></circle>
      <circle cx="88" cy="70" r="4"></circle><circle cx="99" cy="58" r="3"></circle>
    </g>
    <g class="d3-potato__seasoning">
      <circle cx="38" cy="28" r="2"></circle><circle cx="58" cy="22" r="2"></circle>
      <circle cx="82" cy="42" r="2"></circle><circle cx="47" cy="68" r="2"></circle>
      <circle cx="72" cy="67" r="2"></circle>
    </g>
    <path class="d3-potato__pack" d="M22 18h76l-5 62H27L22 18Z"></path>
    <path class="d3-potato__seal" d="M22 18h76l-2 10H24L22 18Z"></path>
    <circle class="d3-potato__badge" cx="91" cy="24" r="15"></circle>
    <path class="d3-potato__check" d="m83 24 6 6 11-12"></path>
  </svg>
  <div>
    <strong><?= esc($potatoLabel) ?></strong>
    <?php if ($potatoNote !== ''): ?><span><?= esc($potatoNote) ?></span><?php endif; ?>
  </div>
</div>
