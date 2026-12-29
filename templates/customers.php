<?php

use App\View;

/** @var array $customers @var string $csrf @var App\Config $config */
?>
<div class="title-row">
  <h1>Clientes</h1>
  <?php if ($config->erpUrl !== ''): ?>
    <form method="post" action="/clientes/importar"><input type="hidden" name="csrf" value="<?= $csrf ?>"><button>Traer de ERPNext</button></form>
  <?php endif ?>
</div>
<table class="list">
  <thead><tr><th>Cliente</th><th>Contacto</th><th class="num">Equipos</th><th class="num">Abiertas</th><th>Inventario automático</th></tr></thead>
  <tbody>
    <?php foreach ($customers as $c): ?>
      <tr>
        <td class="what"><a href="/equipos?cliente=<?= $c['id'] ?>"><?= View::e($c['name']) ?></a><small><?= View::e(implode(', ', array_filter([$c['tax_id'], $c['city']]))) ?></small></td>
        <td><?= View::e($c['email']) ?><br><?= View::e($c['phone']) ?></td>
        <td class="num"><?= $c['equipment'] ?></td>
        <td class="num"><a href="/incidencias?cliente=<?= $c['id'] ?>"><?= $c['open'] ?></a></td>
        <td>
          <?= $c['inventory_at'] === null ? '' : View::dateTime($c['inventory_at']) . '<br>' ?>
          <form method="post" action="/clientes/<?= $c['id'] ?>/clave"><input type="hidden" name="csrf" value="<?= $csrf ?>"><button class="link">Crear una clave</button></form>
        </td>
      </tr>
    <?php endforeach ?>
  </tbody>
</table>
