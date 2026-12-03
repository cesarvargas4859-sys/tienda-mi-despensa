<div class="row justify-content-center align-items-center min-vh-75 py-4">
    <div class="col-12 col-sm-9 col-md-6 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 text-center mb-2">Sistema de Tienda</h1>
                <p class="text-muted text-center small mb-4">Inicia sesión con tu cuenta</p>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger" role="alert">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= e(url('login.entrar')) ?>" id="formularioLogin" novalidate>
                    <?= campoCsrf() ?>

                    <div class="mb-3">
                        <label for="usuario" class="form-label">Usuario</label>
                        <input type="text"
                               class="form-control<?= claseInvalida($errores, 'usuario') ?>"
                               id="usuario"
                               name="usuario"
                               value="<?= e($usuario ?? '') ?>"
                               maxlength="50"
                               autocomplete="username"
                               autofocus
                               required>
                        <?= mensajesError($errores, 'usuario') ?>
                    </div>

                    <div class="mb-3">
                        <label for="clave" class="form-label">Contraseña</label>
                        <input type="password"
                               class="form-control<?= claseInvalida($errores, 'clave') ?>"
                               id="clave"
                               name="clave"
                               autocomplete="current-password"
                               aria-describedby="requisitosClaveLogin"
                               required>
                        <?= mensajesError($errores, 'clave') ?>

                        <ul id="requisitosClaveLogin" class="list-unstyled small mt-2 mb-0 p-2 border rounded bg-light" aria-live="polite">
                            <li data-req-login="minimo" data-cumplido="0" class="text-muted mb-1">○ Al menos 8 caracteres</li>
                            <li data-req-login="mayuscula" data-cumplido="0" class="text-muted mb-1">○ Al menos una letra mayúscula</li>
                            <li data-req-login="minuscula" data-cumplido="0" class="text-muted mb-1">○ Al menos una letra minúscula</li>
                            <li data-req-login="numero" data-cumplido="0" class="text-muted mb-1">○ Al menos un número</li>
                            <li data-req-login="simbolo" data-cumplido="0" class="text-muted">○ Al menos un símbolo, por ejemplo !, @, # o $</li>
                        </ul>
                    </div>

                    <button type="submit" class="btn btn-primary w-100" id="btnIniciarSesion">
                        Iniciar sesión
                    </button>
                </form>

                <script>
                (function () {
                    var input = document.getElementById('clave');
                    var lista = document.getElementById('requisitosClaveLogin');
                    if (!input || !lista) return;

                    var textos = {
                        minimo: 'Al menos 8 caracteres',
                        mayuscula: 'Al menos una letra mayúscula',
                        minuscula: 'Al menos una letra minúscula',
                        numero: 'Al menos un número',
                        simbolo: 'Al menos un símbolo, por ejemplo !, @, # o $'
                    };

                    function actualizar() {
                        lista.classList.remove('d-none');
                        var v = String(input.value || '');
                        var estado = {
                            minimo: v.length >= 8,
                            mayuscula: /[A-Z]/.test(v),
                            minuscula: /[a-z]/.test(v),
                            numero: /[0-9]/.test(v),
                            simbolo: /[^A-Za-z0-9\s]/.test(v)
                        };

                        Object.keys(textos).forEach(function (k) {
                            var li = lista.querySelector('[data-req-login="' + k + '"]');
                            if (!li) return;
                            var ok = Boolean(estado[k]);
                            li.classList.remove('text-muted', 'text-success', 'fw-semibold');
                            li.setAttribute('data-cumplido', ok ? '1' : '0');
                            if (ok) {
                                li.textContent = '✓ ' + textos[k];
                                li.classList.add('text-success', 'fw-semibold');
                            } else {
                                li.textContent = '○ ' + textos[k];
                                li.classList.add('text-muted');
                            }
                        });
                    }

                    ['focus', 'click', 'input', 'keyup', 'change'].forEach(function (ev) {
                        input.addEventListener(ev, actualizar);
                    });
                    input.addEventListener('paste', function () {
                        setTimeout(actualizar, 0);
                    });
                    actualizar();
                })();
                </script>
            </div>
        </div>
    </div>
</div>
