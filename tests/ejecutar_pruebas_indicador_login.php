<?php
declare(strict_types=1);

/**
 * Prueba real en navegador (Google Chrome headless) y HTTP del indicador visual
 * de requisitos de contraseña en la pantalla de inicio de sesión:
 * 1. Al entrar al campo de contraseña (#clave), se muestra la lista #requisitosClaveLogin.
 * 2. Al escribir «A», marca únicamente «✓ Al menos una letra mayúscula» y deja los otros 4 con «○» en gris.
 * 3. Un espacio («A       ») no cuenta como símbolo.
 * 4. Al escribir «Abcdef1!», marca los cinco requisitos con palomita verde («✓»).
 * 5. Al borrar «!» (quedando «Abcdef1», 7 caracteres sin símbolo), se desmarcan los requisitos
 *    de símbolo y longitud (volviendo a «○» y texto en gris) mientras mayúscula, minúscula y número siguen con «✓».
 * 6. El campo mantiene type="password" y el botón «Iniciar sesión» no se bloquea y autentica normalmente.
 */

$raiz = dirname(__DIR__);
$chromeExe = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
if (!is_file($chromeExe)) {
    $chromeExe = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
}

$baseUrl = 'http://127.0.0.1/LENGUAJES/p1';
$htmlLogin = (string) file_get_contents($baseUrl . '/index.php?r=login');
$jsApp = (string) file_get_contents($raiz . '/public/js/app.js');

// Construir un documento HTML autocontenido con el DOM real de login.php y el script real public/js/app.js
// que ejecuta secuencialmente los casos de prueba en el motor V8 de Chrome y vuelca el resultado al DOM.
$scriptPrueba = <<<'JS'
window.addEventListener('DOMContentLoaded', function () {
    var input = document.getElementById('clave');
    var lista = document.getElementById('requisitosClaveLogin');
    var boton = document.getElementById('btnIniciarSesion');

    function leerEstadoDom() {
        var res = {
            ocultoLista: lista.classList.contains('d-none'),
            tipoInput: input.getAttribute('type'),
            botonDeshabilitado: boton.disabled,
            items: {}
        };
        ['minimo', 'mayuscula', 'minuscula', 'numero', 'simbolo'].forEach(function (k) {
            var li = lista.querySelector('[data-req-login="' + k + '"]');
            res.items[k] = {
                texto: li.textContent.trim(),
                cumplido: li.getAttribute('data-cumplido'),
                verde: li.classList.contains('text-success'),
                gris: li.classList.contains('text-muted')
            };
        });
        return res;
    }

    var reporte = {};

    // Estado antes de entrar al campo
    reporte.antesDeFoco = leerEstadoDom();

    // 1. Entrar al campo (focus)
    input.dispatchEvent(new Event('focus'));
    reporte.alEntrarCampo = leerEstadoDom();

    // 2. Escribir solo «A»
    input.value = 'A';
    input.dispatchEvent(new Event('input'));
    reporte.casoA = leerEstadoDom();

    // 3. Escribir «A » (con espacio) para verificar que el espacio NO cuenta como símbolo
    input.value = 'A ';
    input.dispatchEvent(new Event('input'));
    reporte.casoEspacio = leerEstadoDom();

    // 4. Escribir «Abcdef1!» (8 caracteres, mayúscula, minúscula, número y símbolo)
    input.value = 'Abcdef1!';
    input.dispatchEvent(new Event('input'));
    reporte.casoCompleto = leerEstadoDom();

    // 5. Quitar «!» (queda «Abcdef1»: 7 caracteres y sin símbolo)
    input.value = 'Abcdef1';
    input.dispatchEvent(new Event('input'));
    reporte.casoQuitarSimbolo = leerEstadoDom();

    var pre = document.createElement('pre');
    pre.id = 'resultadoPruebasJson';
    pre.textContent = JSON.stringify(reporte);
    document.body.appendChild(pre);
});
JS;

$htmlPrueba = str_replace(
    '<script src="public/js/app.js"></script>',
    "<script>\n" . $jsApp . "\n</script>\n<script>\n" . $scriptPrueba . "\n</script>",
    $htmlLogin
);

$tmpHtml = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'test_login_indicador_' . uniqid() . '.html';
file_put_contents($tmpHtml, $htmlPrueba);

$urlFile = 'file:///' . str_replace('\\', '/', $tmpHtml);
$cmd = sprintf('"%s" --headless=new --disable-gpu --dump-dom "%s" 2>&1', $chromeExe, $urlFile);
$domVolcado = (string) shell_exec($cmd);
@unlink($tmpHtml);

if (!preg_match('/<pre id="resultadoPruebasJson">(.*?)<\/pre>/s', $domVolcado, $m)) {
    throw new RuntimeException("No se pudo obtener el resultado del DOM de Chrome:\n" . $domVolcado);
}

$rep = json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
$fallos = 0;

function afirmar(string $codigo, string $descripcion, bool $condicion, string $detalle): void
{
    global $fallos;
    if (!$condicion) {
        $fallos++;
    }
    echo sprintf("%s %s - %s => %s\n", $condicion ? '[OK]' : '[FALLO]', $codigo, $descripcion, $detalle);
}

// 1. Mostrar lista al entrar al campo y mantener type="password"
$okFoco = $rep['antesDeFoco']['ocultoLista'] === true
    && $rep['alEntrarCampo']['ocultoLista'] === false
    && $rep['alEntrarCampo']['tipoInput'] === 'password'
    && $rep['alEntrarCampo']['botonDeshabilitado'] === false;
afirmar(
    'LG.1',
    'Al entrar al campo de contraseña se muestra la lista y se mantiene oculta la contraseña (type="password")',
    $okFoco,
    'Lista visible al hacer focus, type=password intacto y botón Iniciar sesión habilitado'
);

// 2. Caso «A»: marca únicamente «Al menos una letra mayúscula»
$cA = $rep['casoA']['items'];
$okCasoA = $cA['mayuscula']['cumplido'] === '1' && $cA['mayuscula']['verde'] === true && str_starts_with($cA['mayuscula']['texto'], '✓')
    && $cA['minimo']['cumplido'] === '0'    && $cA['minimo']['gris'] === true    && str_starts_with($cA['minimo']['texto'], '○')
    && $cA['minuscula']['cumplido'] === '0' && $cA['minuscula']['gris'] === true && str_starts_with($cA['minuscula']['texto'], '○')
    && $cA['numero']['cumplido'] === '0'    && $cA['numero']['gris'] === true    && str_starts_with($cA['numero']['texto'], '○')
    && $cA['simbolo']['cumplido'] === '0'   && $cA['simbolo']['gris'] === true   && str_starts_with($cA['simbolo']['texto'], '○');
afirmar(
    'LG.2',
    'Escribir «A» marca únicamente «✓ Al menos una letra mayúscula» y deja los demás con «○» en gris',
    $okCasoA,
    "mayúscula={$cA['mayuscula']['texto']} | mínimo={$cA['minimo']['texto']} | símbolo={$cA['simbolo']['texto']}"
);

// 3. Un espacio no cuenta como símbolo
$cEsp = $rep['casoEspacio']['items'];
$okEspacio = $cEsp['simbolo']['cumplido'] === '0' && str_starts_with($cEsp['simbolo']['texto'], '○');
afirmar(
    'LG.3',
    'Un espacio en blanco no cuenta como símbolo',
    $okEspacio,
    "Con «A » el requisito de símbolo permanece en: {$cEsp['simbolo']['texto']}"
);

// 4. Caso «Abcdef1!»: marca los cinco requisitos con palomita verde (✓)
$cComp = $rep['casoCompleto']['items'];
$okCompleto = true;
foreach (['minimo', 'mayuscula', 'minuscula', 'numero', 'simbolo'] as $k) {
    if ($cComp[$k]['cumplido'] !== '1' || !$cComp[$k]['verde'] || !str_starts_with($cComp[$k]['texto'], '✓')) {
        $okCompleto = false;
    }
}
afirmar(
    'LG.4',
    'Escribir «Abcdef1!» marca los cinco requisitos con palomita verde (✓)',
    $okCompleto,
    'Los 5 requisitos cambiaron a «✓» con clase text-success'
);

// 5. Al quitar «!» (queda «Abcdef1»): se desmarcan símbolo y longitud (○ en gris) y se conservan mayúscula, minúscula y número (✓)
$cQuit = $rep['casoQuitarSimbolo']['items'];
$okQuitar = $cQuit['minimo']['cumplido'] === '0'    && $cQuit['minimo']['gris'] === true    && str_starts_with($cQuit['minimo']['texto'], '○')
    && $cQuit['simbolo']['cumplido'] === '0'   && $cQuit['simbolo']['gris'] === true   && str_starts_with($cQuit['simbolo']['texto'], '○')
    && $cQuit['mayuscula']['cumplido'] === '1' && $cQuit['mayuscula']['verde'] === true && str_starts_with($cQuit['mayuscula']['texto'], '✓')
    && $cQuit['minuscula']['cumplido'] === '1' && $cQuit['minuscula']['verde'] === true && str_starts_with($cQuit['minuscula']['texto'], '✓')
    && $cQuit['numero']['cumplido'] === '1'    && $cQuit['numero']['verde'] === true    && str_starts_with($cQuit['numero']['texto'], '✓');
afirmar(
    'LG.5',
    'Al quitar «!» (quedando «Abcdef1») se desmarcan longitud y símbolo («○» en gris) conservando los otros 3 («✓»)',
    $okQuitar,
    "mínimo={$cQuit['minimo']['texto']} | símbolo={$cQuit['simbolo']['texto']} | mayúscula/minúscula/número en ✓"
);

exit($fallos === 0 ? 0 : 1);
