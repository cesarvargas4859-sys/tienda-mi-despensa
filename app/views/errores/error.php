<div class="row justify-content-center my-4">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="card shadow-sm border-danger">
            <div class="card-body p-4 text-center">
                <h1 class="h4 text-danger mb-3">Error <?= (int) ($codigo ?? 400) ?></h1>
                <p class="mb-4"><?= e($mensaje ?? 'No se pudo completar la operación.') ?></p>
                <div class="d-flex justify-content-center gap-2">
                    <?php if (!empty($usuarioActual)): ?>
                        <a href="<?= e(url('inicio')) ?>" class="btn btn-primary">Ir al inicio</a>
                    <?php else: ?>
                        <a href="<?= e(url('login')) ?>" class="btn btn-primary">Iniciar sesión</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
