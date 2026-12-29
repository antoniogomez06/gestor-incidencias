<?php

/** @var string $csrf @var App\Config $config */
?>
<div class="login sheet">
  <h1>Gestor de incidencias</h1>
  <form method="post" action="/entrar" class="stack" id="login">
    <input type="hidden" name="csrf" value="<?= $csrf ?>">
    <label>Correo <input type="email" name="email" required autocomplete="username" autofocus></label>
    <label>Contraseña <input type="password" name="password" required autocomplete="current-password"></label>
    <button>Entrar</button>
  </form>
  <?php if ($config->demo): ?>
    <div class="demo">
      <p>Es una demo con datos inventados. Entra como:</p>
      <button type="button" class="plain" data-demo="responsable@demo.example">Responsable</button>
      <button type="button" class="plain" data-demo="tecnico@demo.example">Técnico</button>
      <button type="button" class="plain" data-demo="cliente@demo.example">Cliente</button>
    </div>
  <?php endif ?>
</div>
