<?php

use App\View;

/** @var array $summary @var array $months @var array $technicians @var array $troublesome @var array $warranties */
$top = max(1, ...array_map(static fn (array $m): int => max((int) $m['opened'], (int) $m['solved']), $months));
$height = static fn (int|string $value): float => round(150 * (int) $value / $top, 1);
?>
<div class="title-row">
  <h1>Informes</h1>
  <a class="button" href="/informes/incidencias.csv">Descargar incidencias (CSV)</a>
</div>

<ul class="counts">
  <li><a href="/incidencias"><b><?= $summary['open'] ?></b> abiertas</a></li>
  <li><a href="/incidencias?tecnico=none"><b><?= $summary['unassigned'] ?></b> sin técnico</a></li>
  <li class="late"><a href="/incidencias?estado=overdue"><b><?= $summary['overdue'] ?></b> fuera de plazo</a></li>
  <li class="waiting"><a href="/incidencias?estado=waiting"><b><?= $summary['waiting'] ?></b> esperando al cliente</a></li>
</ul>

<section class="sheet">
  <h2>Entradas y salidas por mes</h2>
  <p class="legend"><span class="key-in">Abiertas</span> <span class="key-out">Resueltas</span></p>
  <div class="chart-scroll">
    <svg class="chart" viewBox="0 0 720 205" role="img" aria-label="Incidencias abiertas y resueltas en los últimos doce meses. Los datos están en la tabla de abajo.">
      <line x1="0" y1="165" x2="720" y2="165"/>
      <?php foreach ($months as $i => $m): $x = $i * 60 + 10 ?>
        <rect class="in" x="<?= $x ?>" y="<?= 165 - $height($m['opened']) ?>" width="18" height="<?= $height($m['opened']) ?>"/>
        <rect class="out" x="<?= $x + 20 ?>" y="<?= 165 - $height($m['solved']) ?>" width="18" height="<?= $height($m['solved']) ?>"/>
        <text x="<?= $x + 19 ?>" y="185"><?= View::month($m['month']) ?></text>
      <?php endforeach ?>
    </svg>
  </div>
  <details>
    <summary>Ver los números</summary>
    <table class="list small">
      <thead><tr><th>Mes</th><th class="num">Abiertas</th><th class="num">Resueltas</th><th class="num">A tiempo</th></tr></thead>
      <tbody><?php foreach ($months as $m): ?><tr><td><?= View::month($m['month']) . ' ' . substr($m['month'], 0, 4) ?></td><td class="num"><?= $m['opened'] ?></td><td class="num"><?= $m['solved'] ?></td><td class="num"><?= $m['on_time'] === null ? '' : "{$m['on_time']} %" ?></td></tr><?php endforeach ?></tbody>
    </table>
  </details>
</section>

<div class="columns">
  <section class="sheet">
    <h2>Por técnico, último año</h2>
    <table class="list small">
      <thead><tr><th>Técnico</th><th class="num">Abiertas</th><th class="num">Resueltas</th><th class="num">A tiempo</th></tr></thead>
      <tbody><?php foreach ($technicians as $t): ?><tr><td><?= View::e($t['name']) ?></td><td class="num"><?= $t['open'] ?></td><td class="num"><?= $t['solved'] ?></td><td class="num"><?= $t['on_time'] === null ? '' : "{$t['on_time']} %" ?></td></tr><?php endforeach ?></tbody>
    </table>
  </section>

  <section class="sheet">
    <h2>El equipo que más falla de cada cliente</h2>
    <?php if ($troublesome === []): ?><p class="soft">Ninguno ha fallado tres veces en el último año.</p><?php endif ?>
    <ul class="plain-list">
      <?php foreach ($troublesome as $e): ?>
        <li><a href="/equipos/<?= $e['id'] ?>"><?= View::e($e['equipment']) ?></a> de <?= View::e($e['customer']) ?><br>
          <span class="soft"><?= $e['tickets'] ?> incidencias. La media de sus equipos es <?= number_format((float) $e['average'], 1, ',', '.') ?></span></li>
      <?php endforeach ?>
    </ul>
  </section>
</div>

<section class="sheet">
  <h2>Garantías que acaban en tres meses</h2>
  <?php if ($warranties === []): ?><p class="soft">Ninguna.</p><?php endif ?>
  <ul class="plain-list">
    <?php foreach ($warranties as $w): ?><li><a href="/equipos/<?= $w['id'] ?>"><?= View::e($w['equipment']) ?></a> de <?= View::e($w['customer']) ?>. <span class="soft"><?= View::day($w['warranty_until']) ?>, quedan <?= $w['days'] ?> días</span></li><?php endforeach ?>
  </ul>
</section>
