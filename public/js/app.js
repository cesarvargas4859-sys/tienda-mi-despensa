// =============================================================================
// ARCHIVO: public/js/app.js
// ÍNDICE RÁPIDO DE SECCIONES:
//   BLOQUE 1 -> TARJETA (Tabla de prefijos, banco/etiqueta y cálculo de recargo)
//   BLOQUE 2 -> VENTAS Y COMPRAS (Formato 0000-0000-0000-0000, efectivo y cobro)
//   BLOQUE 3 -> USUARIOS Y PRODUCTOS (Requisitos de contraseña y confirmaciones)
// =============================================================================

(function () {
    'use strict';

    // =========================================================================
    // BLOQUE 1: TARJETA — TABLA ACADÉMICA DE PREFIJOS Y CÁLCULO DE RECARGO
    // =========================================================================

    var CATALOGO_PREFIJOS = {
        '1000': { banco: 'Banorte',          porcentaje: '0.08', factor: 0.0008 },
        '1100': { banco: 'BBVA',             porcentaje: '0.08', factor: 0.0008 },
        '1110': { banco: 'Banamex',          porcentaje: '0.08', factor: 0.0008 },
        '1111': { banco: 'Banco Azteca',     porcentaje: '0.10', factor: 0.0010 },
        '1112': { banco: 'Santander',        porcentaje: '0.10', factor: 0.0010 },
        '1122': { banco: 'American Express', porcentaje: '0.10', factor: 0.0010 },
        '1123': { banco: 'Otro',             porcentaje: '0.15', factor: 0.0015 }
    };

    function identificarPrefijoTarjeta(digitos) {
        var limpio = (digitos || '').replace(/\D+/g, '');
        if (limpio.length < 4) {
            return {
                prefijo: limpio,
                banco: '',
                marca: '',
                porcentaje: '0.00',
                factor: 0,
                reconocida: false,
                estado: 'incompleto'
            };
        }

        var prefijo = limpio.substring(0, 4);
        if (Object.prototype.hasOwnProperty.call(CATALOGO_PREFIJOS, prefijo)) {
            var item = CATALOGO_PREFIJOS[prefijo];
            return {
                prefijo: prefijo,
                banco: item.banco,
                marca: item.banco,
                porcentaje: item.porcentaje,
                factor: item.factor,
                reconocida: true,
                estado: 'reconocido'
            };
        }

        return {
            prefijo: prefijo,
            banco: 'Prefijo no reconocido',
            marca: 'Prefijo no reconocido',
            porcentaje: '0.00',
            factor: 0,
            reconocida: false,
            estado: 'no_reconocido'
        };
    }

    // =========================================================================
    // BLOQUE 2: VENTAS Y COMPRAS — FORMATO DE TARJETA, RECARGO Y EFECTIVO
    // =========================================================================

    function aCentavos(texto) {
        return Math.round(parseFloat(texto) * 100);
    }

    function deCentavos(centavos) {
        return (centavos / 100).toFixed(2);
    }

    function calcularDesgloseOperacion(importeProductosCentavos, metodoPago, digitosTarjeta) {
        var baseStr = deCentavos(importeProductosCentavos);
        if (metodoPago !== 'Tarjeta') {
            return {
                banco: '',
                estado: 'efectivo',
                reconocida: true,
                importeProductos: baseStr,
                porcentajeRecargo: '0.00',
                importeRecargo: '0.00',
                totalPagar: baseStr
            };
        }

        var info = identificarPrefijoTarjeta(digitosTarjeta);
        if (!info.reconocida) {
            return {
                banco: info.banco,
                estado: info.estado,
                reconocida: false,
                importeProductos: baseStr,
                porcentajeRecargo: '0.00',
                importeRecargo: '0.00',
                totalPagar: baseStr
            };
        }

        var importeFloat = importeProductosCentavos / 100.0;
        var recargoRedondeado = Math.round((importeFloat * info.factor + Number.EPSILON) * 100) / 100;
        var recargoStr = recargoRedondeado.toFixed(2);
        var totalCentavos = importeProductosCentavos + aCentavos(recargoStr);

        return {
            banco: info.banco,
            estado: 'reconocido',
            reconocida: true,
            importeProductos: baseStr,
            porcentajeRecargo: info.porcentaje,
            importeRecargo: recargoStr,
            totalPagar: deCentavos(totalCentavos)
        };
    }

    function inicializarFormularioCobro() {
        var formCobro = document.getElementById('formularioCobro');
        if (!formCobro) {
            return;
        }

        var totalCentavos = aCentavos(formCobro.getAttribute('data-total') || '0');
        var modulo = formCobro.getAttribute('data-modulo') || 'venta';
        var seccionEfectivo = document.getElementById('seccionEfectivo');
        var seccionTarjeta = document.getElementById('seccionTarjeta');
        var seccionTransferencia = document.getElementById('seccionTransferencia');
        var inputEfectivo = document.getElementById('monto_recibido');
        var estadoCambio = document.getElementById('estadoCambioEfectivo');
        var inputTarjeta = document.getElementById('numero_tarjeta');
        var insigniaMarca = document.getElementById('insigniaMarcaTarjeta');
        var bancoTarjetaTexto = document.getElementById('bancoTarjetaTexto');
        var importeProductosTexto = document.getElementById('importeProductosTexto');
        var porcentajeRecargoTexto = document.getElementById('porcentajeRecargoTexto');
        var importeRecargoTexto = document.getElementById('importeRecargoTexto');
        var totalConRecargoTexto = document.getElementById('totalConRecargoTexto');
        var totalOperacionTexto = document.getElementById('totalOperacionTexto');
        var inputTotalEsperado = document.getElementById('inputTotalEsperado');
        var botonConfirmar = document.getElementById('botonConfirmarOperacion');

        function obtenerMetodoSeleccionado() {
            var radioSel = formCobro.querySelector('input[name="metodo_pago"]:checked');
            return radioSel ? radioSel.value : 'Efectivo';
        }

        function actualizarResumenCobro() {
            var metodo = obtenerMetodoSeleccionado();
            var digitos = inputTarjeta ? inputTarjeta.value.replace(/\D+/g, '').substring(0, 16) : '';
            var desglose = calcularDesgloseOperacion(totalCentavos, metodo, digitos);

            if (importeProductosTexto) {
                importeProductosTexto.textContent = desglose.importeProductos;
            }
            if (porcentajeRecargoTexto) {
                porcentajeRecargoTexto.textContent = desglose.porcentajeRecargo + ' %';
            }
            if (importeRecargoTexto) {
                importeRecargoTexto.textContent = desglose.importeRecargo;
            }
            if (totalConRecargoTexto) {
                totalConRecargoTexto.textContent = desglose.totalPagar;
            }
            if (totalOperacionTexto) {
                totalOperacionTexto.textContent = desglose.totalPagar;
            }
            if (inputTotalEsperado) {
                inputTotalEsperado.value = desglose.totalPagar;
            }

            if (bancoTarjetaTexto) {
                bancoTarjetaTexto.textContent = desglose.banco;
                bancoTarjetaTexto.className = desglose.estado === 'no_reconocido'
                    ? 'text-danger fw-bold'
                    : 'text-dark fw-semibold';
            }

            if (insigniaMarca) {
                if (desglose.estado === 'reconocido') {
                    insigniaMarca.textContent = desglose.banco + ' (' + desglose.porcentajeRecargo + ' %)';
                    insigniaMarca.className = 'badge bg-primary';
                } else if (desglose.estado === 'no_reconocido') {
                    insigniaMarca.textContent = 'Prefijo no reconocido';
                    insigniaMarca.className = 'badge bg-danger';
                } else {
                    insigniaMarca.textContent = 'Tarjeta';
                    insigniaMarca.className = 'badge bg-secondary';
                }
            }

            if (botonConfirmar) {
                var prefijoTexto = modulo === 'compra' ? 'Confirmar compra ($' : 'Confirmar y registrar venta ($';
                botonConfirmar.textContent = prefijoTexto + desglose.totalPagar + ')';
                botonConfirmar.disabled = (metodo === 'Tarjeta' && desglose.estado === 'no_reconocido');
            }
        }

        // 2.1 Alternar entre Efectivo, Tarjeta y Transferencia bancaria
        var radiosMetodo = formCobro.querySelectorAll('input[name="metodo_pago"]');
        radiosMetodo.forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (seccionEfectivo) {
                    seccionEfectivo.classList.toggle('d-none', radio.value !== 'Efectivo');
                }
                if (seccionTarjeta) {
                    seccionTarjeta.classList.toggle('d-none', radio.value !== 'Tarjeta');
                }
                if (seccionTransferencia) {
                    seccionTransferencia.classList.toggle('d-none', radio.value !== 'Transferencia bancaria');
                }
                actualizarResumenCobro();
            });
        });

        // 2.2 Formato automático del número de tarjeta 0000-0000-0000-0000 e identificación de prefijo
        if (inputTarjeta) {
            inputTarjeta.addEventListener('input', function () {
                var soloDigitos = inputTarjeta.value.replace(/\D+/g, '').substring(0, 16);
                var grupos = soloDigitos.match(/.{1,4}/g);
                inputTarjeta.value = grupos ? grupos.join('-') : '';
                actualizarResumenCobro();
            });
        }

        // 2.3 Formato automático de la fecha de vencimiento MM/AA (ejemplo: 12/30)
        var inputVencimiento = document.getElementById('vencimiento_tarjeta');
        if (inputVencimiento) {
            inputVencimiento.addEventListener('input', function () {
                var digitos = inputVencimiento.value.replace(/\D+/g, '').substring(0, 4);
                if (digitos.length >= 3) {
                    inputVencimiento.value = digitos.substring(0, 2) + '/' + digitos.substring(2, 4);
                } else {
                    inputVencimiento.value = digitos;
                }
            });
        }

        // 2.4 Solo números en CVV
        var inputCvv = document.getElementById('cvv_tarjeta');
        if (inputCvv) {
            inputCvv.addEventListener('input', function () {
                inputCvv.value = inputCvv.value.replace(/\D+/g, '').substring(0, 4);
            });
        }

        // 2.5 Cálculo en vivo del cambio o dinero faltante en efectivo
        if (inputEfectivo && estadoCambio) {
            var actualizarCambio = function () {
                var valor = inputEfectivo.value.trim();
                estadoCambio.classList.remove('text-muted', 'text-danger', 'text-success');

                if (valor === '') {
                    estadoCambio.textContent = 'Ingresa el importe recibido para calcular el cambio.';
                    estadoCambio.classList.add('text-muted');
                    return;
                }
                if (/^-/.test(valor) || !/^\d+(\.\d{1,2})?$/.test(valor)) {
                    estadoCambio.textContent = 'Ingresa un importe numérico no negativo con hasta 2 decimales.';
                    estadoCambio.classList.add('text-danger');
                    return;
                }
                var recibidoCentavos = aCentavos(valor);
                if (recibidoCentavos < totalCentavos) {
                    var faltan = deCentavos(totalCentavos - recibidoCentavos);
                    estadoCambio.textContent = 'Importe insuficiente: faltan $' + faltan + '.';
                    estadoCambio.classList.add('text-danger');
                } else {
                    var cambio = deCentavos(recibidoCentavos - totalCentavos);
                    estadoCambio.textContent = 'Cambio a entregar: $' + cambio;
                    estadoCambio.classList.add('text-success');
                }
            };
            inputEfectivo.addEventListener('input', actualizarCambio);
            if (inputEfectivo.value !== '') {
                actualizarCambio();
            }
        }

        actualizarResumenCobro();

        // 2.6 Validación al enviar el formulario de venta o compra
        var enviando = false;
        formCobro.addEventListener('submit', function (evento) {
            if (enviando) {
                evento.preventDefault();
                return;
            }
            if (formCobro.getAttribute('data-omitir-validacion-cliente') === '1') {
                return;
            }

            limpiarErroresCliente(formCobro);
            var metodo = obtenerMetodoSeleccionado();
            var hayErrores = false;

            if (metodo === 'Efectivo' && modulo === 'venta' && inputEfectivo) {
                var txtRecibido = inputEfectivo.value.trim();
                if (txtRecibido === '') {
                    mostrarErrorCampo(inputEfectivo, ['Ingresa el dinero recibido en efectivo.']);
                    hayErrores = true;
                } else if (/^-\d+/.test(txtRecibido)) {
                    mostrarErrorCampo(inputEfectivo, ['El dinero recibido no puede ser negativo.']);
                    hayErrores = true;
                } else if (!/^\d+(\.\d{1,2})?$/.test(txtRecibido)) {
                    mostrarErrorCampo(inputEfectivo, ['El dinero recibido debe ser un importe numérico válido.']);
                    hayErrores = true;
                } else if (aCentavos(txtRecibido) < totalCentavos) {
                    var faltaStr = deCentavos(totalCentavos - aCentavos(txtRecibido));
                    mostrarErrorCampo(inputEfectivo, [
                        'El dinero recibido ($' + txtRecibido + ') es menor que el total ($' + deCentavos(totalCentavos) + '). Faltan $' + faltaStr + '.'
                    ]);
                    hayErrores = true;
                }
            } else if (metodo === 'Tarjeta' && inputTarjeta) {
                var digitos = inputTarjeta.value.replace(/[\s-]+/g, '');
                var infoPrefijo = identificarPrefijoTarjeta(digitos);
                if (digitos === '' || !/^\d+$/.test(digitos)) {
                    mostrarErrorCampo(inputTarjeta, ['Ingresa el número de tarjeta en formato 0000-0000-0000-0000.']);
                    hayErrores = true;
                } else if (digitos.length < 4) {
                    mostrarErrorCampo(inputTarjeta, ['El número de tarjeta está incompleto.']);
                    hayErrores = true;
                } else if (!infoPrefijo.reconocida) {
                    mostrarErrorCampo(inputTarjeta, ['Prefijo no reconocido. No es posible confirmar el pago simulado.']);
                    hayErrores = true;
                } else if (digitos.length !== 16) {
                    mostrarErrorCampo(inputTarjeta, ['El número de tarjeta debe tener 16 dígitos (0000-0000-0000-0000).']);
                    hayErrores = true;
                }

                var venc = formCobro.elements['vencimiento_tarjeta'];
                if (venc && venc.value.trim() !== '' && !/^(0[1-9]|1[0-2])\/\d{2}$/.test(venc.value.trim())) {
                    mostrarErrorCampo(venc, ['Indica el vencimiento en formato MM/AA (ejemplo: 12/30).']);
                    hayErrores = true;
                }
                var cvv = formCobro.elements['cvv_tarjeta'];
                if (cvv && cvv.value.trim() !== '' && !/^\d{3,4}$/.test(cvv.value.trim())) {
                    mostrarErrorCampo(cvv, ['Ingresa un código CVV válido de 3 o 4 dígitos.']);
                    hayErrores = true;
                }
            }

            if (hayErrores) {
                evento.preventDefault();
                return;
            }

            enviando = true;
            if (botonConfirmar) {
                botonConfirmar.disabled = true;
            }
        });
    }

    // =========================================================================
    // BLOQUE 3: USUARIOS Y PRODUCTOS — CONTRASEÑAS Y CONFIRMACIONES
    // =========================================================================

    function evaluarRequisitosClave(clave) {
        var texto = String(clave || '');
        return {
            minimo: texto.length >= 8,
            mayuscula: /[A-Z]/.test(texto),
            minuscula: /[a-z]/.test(texto),
            numero: /[0-9]/.test(texto),
            // Un espacio no cuenta como símbolo
            simbolo: /[^A-Za-z0-9\s]/.test(texto)
        };
    }

    function actualizarRequisitosClaveLogin(clave) {
        var listaLogin = document.getElementById('requisitosClaveLogin');
        if (!listaLogin) {
            return null;
        }

        var estado = evaluarRequisitosClave(clave);
        var textosLogin = {
            minimo: 'Al menos 8 caracteres',
            mayuscula: 'Al menos una letra mayúscula',
            minuscula: 'Al menos una letra minúscula',
            numero: 'Al menos un número',
            simbolo: 'Al menos un símbolo, por ejemplo !, @, # o $'
        };

        Object.keys(textosLogin).forEach(function (llave) {
            var item = listaLogin.querySelector('[data-req-login="' + llave + '"]');
            if (!item) {
                return;
            }
            var cumplido = Boolean(estado[llave]);
            item.classList.remove('text-muted', 'text-success', 'fw-semibold');
            item.setAttribute('data-cumplido', cumplido ? '1' : '0');

            if (cumplido) {
                item.textContent = '✓ ' + textosLogin[llave];
                item.classList.add('text-success', 'fw-semibold');
            } else {
                item.textContent = '○ ' + textosLogin[llave];
                item.classList.add('text-muted');
            }
        });

        return estado;
    }

    function mensajesFaltantesClave(clave) {
        var estado = evaluarRequisitosClave(clave);
        var faltantes = [];
        if (!estado.minimo) {
            faltantes.push('La contraseña debe tener al menos 8 caracteres.');
        }
        if (!estado.mayuscula) {
            faltantes.push('La contraseña debe incluir al menos una letra mayúscula.');
        }
        if (!estado.minuscula) {
            faltantes.push('La contraseña debe incluir al menos una letra minúscula.');
        }
        if (!estado.numero) {
            faltantes.push('La contraseña debe incluir al menos un número.');
        }
        if (!estado.simbolo) {
            faltantes.push('La contraseña debe incluir al menos un símbolo (por ejemplo: @ # $ % & * !).');
        }
        return faltantes;
    }

    function actualizarListaRequisitos(clave) {
        var lista = document.getElementById('requisitosClave');
        if (!lista) {
            return;
        }

        var estado = evaluarRequisitosClave(clave);
        var textos = {
            minimo: 'Mínimo 8 caracteres',
            mayuscula: 'Al menos una letra mayúscula (A-Z)',
            minuscula: 'Al menos una letra minúscula (a-z)',
            numero: 'Al menos un número (0-9)',
            simbolo: 'Al menos un símbolo (@ # $ % & * !)'
        };

        Object.keys(estado).forEach(function (llave) {
            var item = lista.querySelector('[data-req="' + llave + '"]');
            if (!item) {
                return;
            }
            item.classList.remove('text-muted', 'text-success', 'text-danger');
            if (clave === '') {
                item.textContent = '• ' + textos[llave];
                item.classList.add('text-muted');
            } else if (estado[llave]) {
                item.textContent = '✓ ' + textos[llave];
                item.classList.add('text-success');
            } else {
                item.textContent = '✗ ' + textos[llave];
                item.classList.add('text-danger');
            }
        });
    }

    function limpiarErroresCliente(formulario) {
        formulario.querySelectorAll('.error-cliente').forEach(function (nodo) {
            nodo.remove();
        });
        formulario.querySelectorAll('.is-invalid-cliente').forEach(function (campo) {
            campo.classList.remove('is-invalid', 'is-invalid-cliente');
        });
    }

    function mostrarErrorCampo(campo, mensajes) {
        if (!campo || !mensajes.length) {
            return;
        }
        campo.classList.add('is-invalid', 'is-invalid-cliente');
        var contenedor = document.createElement('div');
        contenedor.className = 'invalid-feedback d-block error-cliente';
        mensajes.forEach(function (msg) {
            var linea = document.createElement('div');
            linea.textContent = msg;
            contenedor.appendChild(linea);
        });
        campo.parentNode.appendChild(contenedor);
    }

    document.addEventListener('DOMContentLoaded', function () {
        inicializarFormularioCobro();

        var campoClave = document.querySelector('input[data-validar-clave="1"]');
        if (campoClave) {
            campoClave.addEventListener('input', function () {
                actualizarListaRequisitos(campoClave.value);
            });
        }

        var formLogin = document.getElementById('formularioLogin');
        if (formLogin) {
            var inputClaveLogin = formLogin.querySelector('#clave');
            var listaReqLogin = document.getElementById('requisitosClaveLogin');

            if (inputClaveLogin && listaReqLogin) {
                var mostrarYActualizarReqLogin = function () {
                    listaReqLogin.classList.remove('d-none');
                    actualizarRequisitosClaveLogin(inputClaveLogin.value);
                };

                inputClaveLogin.addEventListener('focus', mostrarYActualizarReqLogin);
                inputClaveLogin.addEventListener('click', mostrarYActualizarReqLogin);
                inputClaveLogin.addEventListener('input', mostrarYActualizarReqLogin);
                inputClaveLogin.addEventListener('paste', function () {
                    setTimeout(mostrarYActualizarReqLogin, 0);
                });

                if (document.activeElement === inputClaveLogin || inputClaveLogin.value !== '') {
                    mostrarYActualizarReqLogin();
                }
            }

            formLogin.addEventListener('submit', function (evento) {
                if (formLogin.getAttribute('data-omitir-validacion-cliente') === '1') {
                    return;
                }
                limpiarErroresCliente(formLogin);
                var hayErrores = false;
                var usuario = formLogin.elements['usuario'];
                var clave = formLogin.elements['clave'];

                if (usuario && usuario.value.trim() === '') {
                    mostrarErrorCampo(usuario, ['Escribe tu nombre de usuario.']);
                    hayErrores = true;
                }
                if (clave && clave.value === '') {
                    mostrarErrorCampo(clave, ['Escribe tu contraseña.']);
                    hayErrores = true;
                }
                if (hayErrores) {
                    evento.preventDefault();
                }
            });
        }

        var formUsuario = document.getElementById('formularioUsuario');
        if (formUsuario) {
            formUsuario.addEventListener('submit', function (evento) {
                if (formUsuario.getAttribute('data-omitir-validacion-cliente') === '1') {
                    return;
                }
                limpiarErroresCliente(formUsuario);
                var hayErrores = false;

                var usuario = formUsuario.elements['usuario'];
                var nombre = formUsuario.elements['nombre'];
                var correo = formUsuario.elements['correo'];
                var rol = formUsuario.elements['rol'];
                var clave = formUsuario.elements['clave'];
                var confirmacion = formUsuario.elements['clave_confirmacion'];
                var obligatoria = clave && clave.getAttribute('data-obligatoria') === '1';

                if (usuario && usuario.value.trim() === '') {
                    mostrarErrorCampo(usuario, ['El campo Usuario es obligatorio y no puede contener solo espacios.']);
                    hayErrores = true;
                }
                if (nombre && nombre.value.trim() === '') {
                    mostrarErrorCampo(nombre, ['El campo Nombre es obligatorio y no puede contener solo espacios.']);
                    hayErrores = true;
                }
                if (correo) {
                    var valorCorreo = correo.value.trim();
                    if (valorCorreo === '') {
                        mostrarErrorCampo(correo, ['El campo Correo es obligatorio y no puede contener solo espacios.']);
                        hayErrores = true;
                    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(valorCorreo)) {
                        mostrarErrorCampo(correo, ['El correo no tiene un formato válido (ejemplo: nombre@dominio.com).']);
                        hayErrores = true;
                    }
                }
                if (rol && rol.value.trim() === '') {
                    mostrarErrorCampo(rol, ['El campo Rol es obligatorio.']);
                    hayErrores = true;
                }
                if (clave && (obligatoria || clave.value !== '')) {
                    if (clave.value === '') {
                        mostrarErrorCampo(clave, ['Escribe una contraseña.']);
                        hayErrores = true;
                    } else {
                        var faltan = mensajesFaltantesClave(clave.value);
                        if (faltan.length > 0) {
                            mostrarErrorCampo(clave, faltan);
                            hayErrores = true;
                        }
                    }
                    if (confirmacion && confirmacion.value !== clave.value) {
                        mostrarErrorCampo(confirmacion, ['La confirmación no coincide con la contraseña.']);
                        hayErrores = true;
                    }
                }

                if (hayErrores) {
                    evento.preventDefault();
                }
            });
        }

        var formProducto = document.getElementById('formularioProducto');
        if (formProducto) {
            formProducto.addEventListener('submit', function (evento) {
                if (formProducto.getAttribute('data-omitir-validacion-cliente') === '1') {
                    return;
                }
                limpiarErroresCliente(formProducto);
                var hayErrores = false;

                var codBarras = formProducto.elements['cod_barras'];
                var nombre = formProducto.elements['nombre'];
                var cantidad = formProducto.elements['cantidad'];
                var costoCompra = formProducto.elements['costo_compra'];
                var costoVenta = formProducto.elements['costo_venta'];

                if (codBarras && codBarras.value.trim() === '') {
                    mostrarErrorCampo(codBarras, ['El campo Código de barras es obligatorio y no puede contener solo espacios.']);
                    hayErrores = true;
                }
                if (nombre && nombre.value.trim() === '') {
                    mostrarErrorCampo(nombre, ['El campo Nombre es obligatorio y no puede contener solo espacios.']);
                    hayErrores = true;
                }
                if (cantidad) {
                    var txtCant = cantidad.value.trim();
                    if (txtCant === '') {
                        mostrarErrorCampo(cantidad, ['El campo Existencias es obligatorio.']);
                        hayErrores = true;
                    } else if (/^-\d+/.test(txtCant)) {
                        mostrarErrorCampo(cantidad, ['El campo Existencias no puede ser negativo.']);
                        hayErrores = true;
                    } else if (/^\d+[.,]\d+$/.test(txtCant)) {
                        mostrarErrorCampo(cantidad, ['El campo Existencias debe ser un número entero, sin decimales.']);
                        hayErrores = true;
                    } else if (!/^\d+$/.test(txtCant)) {
                        mostrarErrorCampo(cantidad, ['El campo Existencias debe ser un número.']);
                        hayErrores = true;
                    }
                }

                [
                    { campo: costoCompra, etiqueta: 'Costo de compra' },
                    { campo: costoVenta, etiqueta: 'Precio de venta' }
                ].forEach(function (item) {
                    if (!item.campo) {
                        return;
                    }
                    var txt = item.campo.value.trim();
                    if (txt === '') {
                        mostrarErrorCampo(item.campo, ['El campo ' + item.etiqueta + ' es obligatorio.']);
                        hayErrores = true;
                    } else if (/^-\d+/.test(txt)) {
                        mostrarErrorCampo(item.campo, ['El campo ' + item.etiqueta + ' no puede ser negativo.']);
                        hayErrores = true;
                    } else if (!/^\d+(\.\d+)?$/.test(txt)) {
                        mostrarErrorCampo(item.campo, ['El campo ' + item.etiqueta + ' debe ser un número (usa punto para los decimales).']);
                        hayErrores = true;
                    }
                });

                if (hayErrores) {
                    evento.preventDefault();
                }
            });
        }

        var formulariosEliminar = document.querySelectorAll('.form-confirmar-eliminar');
        formulariosEliminar.forEach(function (formulario) {
            formulario.addEventListener('submit', function (evento) {
                var tipo = formulario.getAttribute('data-tipo') || 'el registro';
                var nombre = formulario.getAttribute('data-nombre') || '';
                var pregunta = '¿Seguro que deseas eliminar ' + tipo +
                    (nombre ? ' «' + nombre + '»' : '') + '?';

                if (!window.confirm(pregunta)) {
                    evento.preventDefault();
                }
            });
        });

        // Botones para copiar CLABE, concepto y referencia numérica de transferencia
        document.querySelectorAll('.btn-copiar-dato').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var valor = btn.getAttribute('data-copiar') || '';
                if (!valor) {
                    return;
                }
                var textoOriginal = btn.textContent;
                var confirmarCopiado = function () {
                    btn.textContent = '¡Copiado!';
                    btn.classList.add('btn-success');
                    btn.classList.remove('btn-outline-primary', 'btn-outline-secondary');
                    setTimeout(function () {
                        btn.textContent = textoOriginal;
                        btn.classList.remove('btn-success');
                        btn.classList.add('btn-outline-primary');
                    }, 1500);
                };

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(valor).then(confirmarCopiado).catch(function () {
                        var tmp = document.createElement('textarea');
                        tmp.value = valor;
                        document.body.appendChild(tmp);
                        tmp.select();
                        document.execCommand('copy');
                        tmp.remove();
                        confirmarCopiado();
                    });
                } else {
                    var tmp = document.createElement('textarea');
                    tmp.value = valor;
                    document.body.appendChild(tmp);
                    tmp.select();
                    document.execCommand('copy');
                    tmp.remove();
                    confirmarCopiado();
                }
            });
        });

        // Evitar doble clic al confirmar pagos por transferencia
        document.querySelectorAll('.form-confirmar-una-vez').forEach(function (formUnaVez) {
            var bloqueado = false;
            formUnaVez.addEventListener('submit', function (ev) {
                if (bloqueado) {
                    ev.preventDefault();
                    return;
                }
                bloqueado = true;
                var submitBtn = formUnaVez.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                }
            });
        });
    });
})();
