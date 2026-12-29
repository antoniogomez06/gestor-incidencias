<?php

use App\Domain\Equipment;
use App\View;

/** @var array $item @var array $customers @var string $csrf */
$new = $item === [];
$field = static fn (string $key): string => View::e($item[$key] ?? '');
?>
<h1><?= $new ? 'Nuevo equipo' : 'Editar equipo' ?></h1>
<form method="post" action="<?= $new ? '/equipos' : "/equipos/{$item['id']}" ?>" class="sheet stack narrow">
  <input type="hidden" name="csrf" value="<?= $csrf ?>">
  <?php if ($new): ?>
    <label>Cliente
      <select name="cliente" required><option value="">Elige uno</option>
        <?php foreach ($customers as $id => $name): ?><option value="<?= $id ?>"><?= View::e($name) ?></option><?php endforeach ?>
      </select>
    </label>
  <?php endif ?>
  <label>Tipo
    <select name="tipo"><?php foreach (Equipment::KINDS as $key => $label): ?><option value="<?= $key ?>"<?= $key === ($item['kind'] ?? 'laptop') ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select>
  </label>
  <div class="pair">
    <label>Marca <input name="marca" required maxlength="60" value="<?= $field('brand') ?>"></label>
    <label>Modelo <input name="modelo" required maxlength="80" value="<?= $field('model') ?>"></label>
  </div>
  <label>Número de serie <input name="serie" required maxlength="80" value="<?= $field('serial') ?>"></label>
  <div class="pair">
    <label>Nombre en la red <input name="nombre" maxlength="80" value="<?= $field('hostname') ?>"></label>
    <label>Sistema <input name="sistema" maxlength="100" value="<?= $field('os') ?>"></label>
  </div>
  <div class="pair">
    <label>Comprado el <input type="date" name="compra" value="<?= $field('purchased_on') ?>"></label>
    <label>Garantía hasta <input type="date" name="garantia" value="<?= $field('warranty_until') ?>"></label>
  </div>
  <button><?= $new ? 'Dar de alta' : 'Guardar cambios' ?></button>
</form>
