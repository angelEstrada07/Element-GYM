/**
 * ============================================================================
 * ELEMENT GYM - Lógica de Interfaz SPA (Vanilla JS ES6+ puro)
 * Comunicación asíncrona con backend PHP mediante fetch() + JSON.
 * ============================================================================
 */

'use strict'

const MENSUALIDAD_BASE = 200

const estadoApp = {
  usuario: null,
  entrenadoresActivos: [],
  catalogoPromociones: [],
  miembrosResumen: [],
  timerBusquedaConsulta: null,
}

document.addEventListener('DOMContentLoaded', () => {
  enlazarEventosNavegacion()
  enlazarEventosLogin()
  enlazarEventosRegistro()
  enlazarEventosConsulta()
  enlazarEventosPagos()
  enlazarEventosLesiones()
  enlazarEventosEntrenadores()
  enlazarEventosPromociones()
  verificarSesionActual()
})

async function apiFetch(url, opciones = {}) {
  const config = {
    method: opciones.method || 'GET',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      ...(opciones.body ? { 'Content-Type': 'application/json' } : {}),
      ...(opciones.headers || {}),
    },
  }

  if (opciones.body !== undefined) {
    config.body =
      typeof opciones.body === 'string'
        ? opciones.body
        : JSON.stringify(opciones.body)
  }

  const respuesta = await fetch(url, config)
  let payload = null
  try {
    payload = await respuesta.json()
  } catch {
    payload = {
      ok: false,
      data: null,
      message: 'Respuesta inválida del servidor.',
    }
  }

  if (respuesta.status === 401 && !url.includes('api/auth.php')) {
    manejarSesionExpirada()
  }

  if (!respuesta.ok || !payload.ok) {
    const error = new Error(payload.message || `Error HTTP ${respuesta.status}`)
    error.status = respuesta.status
    error.payload = payload
    throw error
  }

  return payload
}

function manejarSesionExpirada() {
  estadoApp.usuario = null
  actualizarCabeceraSesion()
  mostrarVista('vista-login')
}

function escaparHtml(valor) {
  if (valor === null || valor === undefined) return ''
  return String(valor)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')
}

function fechaHoyIso() {
  const hoy = new Date()
  const anio = hoy.getFullYear()
  const mes = String(hoy.getMonth() + 1).padStart(2, '0')
  const dia = String(hoy.getDate()).padStart(2, '0')
  return `${anio}-${mes}-${dia}`
}

function sumarDiasIso(fechaIso, dias = 30) {
  if (!fechaIso || !/^\d{4}-\d{2}-\d{2}$/.test(fechaIso)) return ''
  const [y, m, d] = fechaIso.split('-').map(Number)
  const fecha = new Date(Date.UTC(y, m - 1, d))
  fecha.setUTCDate(fecha.getUTCDate() + dias)
  return fecha.toISOString().slice(0, 10)
}

function formatearMoneda(monto) {
  const num = Number(monto || 0)
  return `$${num.toFixed(2)}`
}

function formatearFechaCorta(fechaIso) {
  if (!fechaIso) return 'Sin registro'
  return String(fechaIso).slice(0, 10)
}

function mostrarNotificacion(mensaje, tipo = 'exito') {
  const contenedor = document.getElementById('contenedor-alertas')
  if (!contenedor) return

  const alerta = document.createElement('div')
  alerta.className = `alerta-notificacion alerta-${tipo}`
  alerta.setAttribute('role', 'alert')

  const texto = document.createElement('span')
  texto.textContent = mensaje

  const btnCerrar = document.createElement('button')
  btnCerrar.type = 'button'
  btnCerrar.className = 'btn-cerrar-toast'
  btnCerrar.setAttribute('aria-label', 'Cerrar notificación')
  btnCerrar.textContent = '✕'
  btnCerrar.addEventListener('click', () => alerta.remove())

  alerta.appendChild(texto)
  alerta.appendChild(btnCerrar)
  contenedor.appendChild(alerta)

  setTimeout(() => {
    alerta.style.opacity = '0'
    alerta.style.transform = 'translateX(16px)'
    setTimeout(() => alerta.remove(), 220)
  }, 4000)
}

function mostrarVista(idVista) {
  document.querySelectorAll('.vista').forEach((vista) => {
    vista.classList.add('oculto')
  })

  const destino = document.getElementById(idVista)
  if (!destino) return
  destino.classList.remove('oculto')

  const btnVolverHeader = document.getElementById('btn-volver-menu-header')
  if (btnVolverHeader) {
    if (idVista === 'vista-menu' || idVista === 'vista-login') {
      btnVolverHeader.classList.add('oculto')
    } else {
      btnVolverHeader.classList.remove('oculto')
    }
  }

  window.scrollTo({ top: 0, behavior: 'smooth' })

  if (idVista === 'vista-consulta') {
    cargarMiembrosConsulta()
  } else if (idVista === 'vista-lesiones') {
    cargarVistaLesiones()
  } else if (idVista === 'vista-entrenadores') {
    cargarVistaEntrenadores()
  } else if (idVista === 'vista-promociones') {
    cargarVistaPromociones()
  }
}

function actualizarCabeceraSesion() {
  const barra = document.getElementById('barra-global')
  const nombreEl = document.getElementById('header-usuario-nombre')
  const rolEl = document.getElementById('header-usuario-rol')

  if (!estadoApp.usuario) {
    barra.classList.add('oculto')
    return
  }

  nombreEl.textContent = estadoApp.usuario.nombre
  rolEl.textContent = estadoApp.usuario.rol
  barra.classList.remove('oculto')
  aplicarPermisosRolUI()
}

function aplicarPermisosRolUI() {
  const esAdmin = estadoApp.usuario && estadoApp.usuario.rol === 'ADMIN'
  const tabBtnGestion = document.getElementById('tab-btn-gestion-entrenadores')
  const tabPanelGestion = document.getElementById(
    'tab-panel-gestion-entrenadores',
  )

  if (tabBtnGestion && tabPanelGestion) {
    if (esAdmin) {
      tabBtnGestion.classList.remove('oculto')
    } else {
      tabBtnGestion.classList.add('oculto')
      tabPanelGestion.classList.add('oculto')
      activarPestanaEntrenadores('asignacion')
    }
  }
}

function enlazarEventosNavegacion() {
  document.querySelectorAll('[data-vista]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (!estadoApp.usuario) return
      mostrarVista(btn.getAttribute('data-vista'))
    })
  })

  document
    .querySelectorAll('[data-accion="ir-registro-nuevo"]')
    .forEach((btn) => {
      btn.addEventListener('click', async () => {
        if (!estadoApp.usuario) return
        await prepararFormularioRegistroNuevo()
        mostrarVista('vista-registro')
      })
    })
}

async function verificarSesionActual() {
  try {
    const res = await apiFetch('api/auth.php?action=me')
    estadoApp.usuario = res.data.usuario
    actualizarCabeceraSesion()
    mostrarVista('vista-menu')
  } catch {
    estadoApp.usuario = null
    actualizarCabeceraSesion()
    mostrarVista('vista-login')
  }
}

function enlazarEventosLogin() {
  const formLogin = document.getElementById('form-login')
  const errorBox = document.getElementById('login-error')
  const btnSubmit = document.getElementById('btn-login-submit')

  formLogin.addEventListener('submit', async (e) => {
    e.preventDefault()
    errorBox.classList.add('oculto')
    errorBox.textContent = ''

    const username = document.getElementById('login-usuario').value.trim()
    const password = document.getElementById('login-password').value

    if (!username || !password) {
      errorBox.textContent = 'Ingresa usuario y contraseña.'
      errorBox.classList.remove('oculto')
      return
    }

    btnSubmit.disabled = true
    btnSubmit.textContent = 'Verificando...'

    try {
      const res = await apiFetch('api/auth.php?action=login', {
        method: 'POST',
        body: { username, password },
      })
      estadoApp.usuario = res.data.usuario
      formLogin.reset()
      actualizarCabeceraSesion()
      mostrarNotificacion(`Bienvenido, ${estadoApp.usuario.nombre}.`, 'exito')
      mostrarVista('vista-menu')
    } catch (err) {
      errorBox.textContent = err.message || 'No se pudo iniciar sesión.'
      errorBox.classList.remove('oculto')
    } finally {
      btnSubmit.disabled = false
      btnSubmit.textContent = 'Iniciar Sesión'
    }
  })

  const cerrarSesion = async () => {
    try {
      await apiFetch('api/auth.php?action=logout', { method: 'POST' })
    } catch {}
    estadoApp.usuario = null
    actualizarCabeceraSesion()
    mostrarNotificacion('Sesión cerrada correctamente.', 'info')
    mostrarVista('vista-login')
  }

  document
    .getElementById('btn-cerrar-sesion-header')
    .addEventListener('click', cerrarSesion)
  document
    .getElementById('btn-menu-cerrar-sesion')
    .addEventListener('click', cerrarSesion)
}

async function cargarCatalogosRegistro() {
  const [resEnt, resProm] = await Promise.all([
    apiFetch('api/entrenadores.php'),
    apiFetch('api/promociones.php'),
  ])

  estadoApp.entrenadoresActivos = resEnt.data.entrenadores_activos || []
  estadoApp.catalogoPromociones = resProm.data.catalogo || []

  const selectEnt = document.getElementById('reg-entrenador')
  selectEnt.innerHTML = '<option value="">-- Asignar después --</option>'
  estadoApp.entrenadoresActivos.forEach((ent) => {
    const opt = document.createElement('option')
    opt.value = ent.id_entrenador
    opt.textContent = `${ent.nombre} (${ent.especialidad} · ${ent.turno})`
    selectEnt.appendChild(opt)
  })

  const selectPromo = document.getElementById('reg-promocion')
  selectPromo.innerHTML =
    '<option value="">-- Seleccionar promoción --</option>'
  estadoApp.catalogoPromociones.forEach((p) => {
    const opt = document.createElement('option')
    opt.value = p.id_promocion
    opt.dataset.descuento = p.descuento_pct
    opt.textContent = `${p.nombre} (${Number(p.descuento_pct).toFixed(0)}% desc.)`
    selectPromo.appendChild(opt)
  })
}

function actualizarEstadoCamposLesion() {
  const presenta =
    document.querySelector('input[name="presenta_lesion"]:checked')?.value ===
    '1'
  const tipo = document.getElementById('reg-tipo-lesion')
  const obs = document.getElementById('reg-obs-lesion')

  tipo.disabled = !presenta
  obs.disabled = !presenta
  tipo.required = presenta

  if (!presenta) {
    tipo.value = ''
    obs.value = ''
  }
}

function actualizarEstadoCamposEntrenador() {
  const solicita =
    document.querySelector('input[name="solicita_entrenador"]:checked')
      ?.value === '1'
  const selectEnt = document.getElementById('reg-entrenador')
  selectEnt.disabled = !solicita
  if (!solicita) {
    selectEnt.value = ''
  }
}

function actualizarEstadoCamposPromocion() {
  const aplica =
    document.querySelector('input[name="aplica_promocion"]:checked')?.value ===
    '1'
  const selectPromo = document.getElementById('reg-promocion')
  const obsPromo = document.getElementById('reg-obs-promocion')

  selectPromo.disabled = !aplica
  obsPromo.disabled = !aplica

  if (!aplica) {
    selectPromo.value = ''
    obsPromo.value = ''
  }
  recalcularMontoRegistro()
}

function recalcularMontoRegistro() {
  const idEdicion = document.getElementById('miembro-id-edicion').value
  if (idEdicion) return // En edición no aplica pago inicial

  const aplica =
    document.querySelector('input[name="aplica_promocion"]:checked')?.value ===
    '1'
  const selectPromo = document.getElementById('reg-promocion')
  const montoInput = document.getElementById('reg-monto')

  let descuento = 0
  if (aplica && selectPromo.value) {
    const opt = selectPromo.options[selectPromo.selectedIndex]
    descuento = Number(opt?.dataset?.descuento || 0)
  }

  const calculado = MENSUALIDAD_BASE * (1 - descuento / 100)
  montoInput.value = calculado.toFixed(2)
}

async function prepararFormularioRegistroNuevo() {
  await cargarCatalogosRegistro()

  const form = document.getElementById('form-miembro')
  form.reset()
  document.getElementById('miembro-id-edicion').value = ''

  document.getElementById('registro-titulo').textContent =
    'Registrar Nuevo Miembro'
  document.getElementById('registro-subtitulo').textContent =
    'Completa los datos personales y el pago inicial para activar la membresía por 30 días.'

  document.getElementById('bloque-pago-inicial').classList.remove('oculto')
  document.getElementById('btn-guardar-miembro').classList.remove('oculto')
  document.getElementById('btn-actualizar-miembro').classList.add('oculto')

  const hoy = fechaHoyIso()
  document.getElementById('reg-fecha-inscripcion').value = hoy
  document.getElementById('reg-fecha-pago').value = hoy
  document.getElementById('reg-vencimiento-preview').value = sumarDiasIso(
    hoy,
    30,
  )
  document.getElementById('reg-monto').value = MENSUALIDAD_BASE.toFixed(2)

  document.querySelector('input[name="presenta_lesion"][value="0"]').checked =
    true
  document.querySelector(
    'input[name="solicita_entrenador"][value="0"]',
  ).checked = true
  document.querySelector('input[name="aplica_promocion"][value="0"]').checked =
    true

  actualizarEstadoCamposLesion()
  actualizarEstadoCamposEntrenador()
  actualizarEstadoCamposPromocion()
}

async function abrirEdicionMiembro(idMiembro) {
  try {
    await cargarCatalogosRegistro()
    const res = await apiFetch(`api/miembros.php?id=${idMiembro}`)
    const m = res.data

    document.getElementById('miembro-id-edicion').value = m.id_miembro
    document.getElementById('registro-titulo').textContent =
      `Actualizar Miembro #${m.id_miembro}`
    document.getElementById('registro-subtitulo').textContent =
      'Modifica los datos del socio. Los pagos se gestionan desde Control de Pagos.'

    document.getElementById('bloque-pago-inicial').classList.add('oculto')
    document.getElementById('btn-guardar-miembro').classList.add('oculto')
    document.getElementById('btn-actualizar-miembro').classList.remove('oculto')

    document.getElementById('reg-nombre').value = m.nombre || ''
    document.getElementById('reg-telefono').value = m.telefono || ''
    document.getElementById('reg-fecha-inscripcion').value =
      m.fecha_inscripcion || fechaHoyIso()
    document.getElementById('reg-nivel').value = m.nivel || 'Principiante'

    if (m.lesion_activa) {
      document.querySelector(
        'input[name="presenta_lesion"][value="1"]',
      ).checked = true
      actualizarEstadoCamposLesion()
      document.getElementById('reg-tipo-lesion').value =
        m.lesion_activa.tipo_lesion || ''
      document.getElementById('reg-obs-lesion').value =
        m.lesion_activa.observaciones || ''
    } else {
      document.querySelector(
        'input[name="presenta_lesion"][value="0"]',
      ).checked = true
      actualizarEstadoCamposLesion()
    }

    if (Number(m.solicita_entrenador) === 1) {
      document.querySelector(
        'input[name="solicita_entrenador"][value="1"]',
      ).checked = true
      actualizarEstadoCamposEntrenador()
      document.getElementById('reg-entrenador').value = m.id_entrenador
        ? String(m.id_entrenador)
        : ''
    } else {
      document.querySelector(
        'input[name="solicita_entrenador"][value="0"]',
      ).checked = true
      actualizarEstadoCamposEntrenador()
    }

    if (m.promocion_activa) {
      document.querySelector(
        'input[name="aplica_promocion"][value="1"]',
      ).checked = true
      actualizarEstadoCamposPromocion()
      document.getElementById('reg-promocion').value = String(
        m.promocion_activa.id_promocion,
      )
      document.getElementById('reg-obs-promocion').value =
        m.promocion_activa.observaciones || ''
    } else {
      document.querySelector(
        'input[name="aplica_promocion"][value="0"]',
      ).checked = true
      actualizarEstadoCamposPromocion()
    }

    mostrarVista('vista-registro')
  } catch (err) {
    mostrarNotificacion(err.message, 'error')
  }
}

function enlazarEventosRegistro() {
  document.querySelectorAll('input[name="presenta_lesion"]').forEach((r) => {
    r.addEventListener('change', actualizarEstadoCamposLesion)
  })
  document
    .querySelectorAll('input[name="solicita_entrenador"]')
    .forEach((r) => {
      r.addEventListener('change', actualizarEstadoCamposEntrenador)
    })
  document.querySelectorAll('input[name="aplica_promocion"]').forEach((r) => {
    r.addEventListener('change', actualizarEstadoCamposPromocion)
  })

  document
    .getElementById('reg-promocion')
    .addEventListener('change', recalcularMontoRegistro)

  document.getElementById('reg-fecha-pago').addEventListener('change', (e) => {
    document.getElementById('reg-vencimiento-preview').value = sumarDiasIso(
      e.target.value,
      30,
    )
  })

  document
    .getElementById('btn-cancelar-registro')
    .addEventListener('click', () => {
      const idEdicion = document.getElementById('miembro-id-edicion').value
      mostrarVista(idEdicion ? 'vista-consulta' : 'vista-menu')
    })

  document
    .getElementById('form-miembro')
    .addEventListener('submit', async (e) => {
      e.preventDefault()

      const idEdicion = document.getElementById('miembro-id-edicion').value
      const esEdicion = Boolean(idEdicion)

      const nombre = document.getElementById('reg-nombre').value.trim()
      const telefono = document.getElementById('reg-telefono').value.trim()
      const fechaInscripcion = document.getElementById(
        'reg-fecha-inscripcion',
      ).value
      const nivel = document.getElementById('reg-nivel').value

      const presentaLesion =
        document.querySelector('input[name="presenta_lesion"]:checked')
          ?.value === '1'
      const tipoLesion = document.getElementById('reg-tipo-lesion').value.trim()
      const obsLesion = document.getElementById('reg-obs-lesion').value.trim()

      const solicitaEntrenador =
        document.querySelector('input[name="solicita_entrenador"]:checked')
          ?.value === '1'
      const idEntrenador = solicitaEntrenador
        ? document.getElementById('reg-entrenador').value || null
        : null

      const aplicaPromocion =
        document.querySelector('input[name="aplica_promocion"]:checked')
          ?.value === '1'
      const idPromocion = aplicaPromocion
        ? document.getElementById('reg-promocion').value || null
        : null
      const obsPromo = document.getElementById('reg-obs-promocion').value.trim()

      if (!nombre) {
        mostrarNotificacion('El nombre completo es obligatorio.', 'error')
        return
      }
      if (!/^\d{10}$/.test(telefono)) {
        mostrarNotificacion(
          'El teléfono debe tener exactamente 10 dígitos numéricos.',
          'error',
        )
        return
      }
      if (presentaLesion && !tipoLesion) {
        mostrarNotificacion('Indica el tipo o zona de lesión.', 'error')
        return
      }
      if (aplicaPromocion && !idPromocion) {
        mostrarNotificacion('Selecciona un tipo de promoción.', 'error')
        return
      }

      const payload = {
        nombre,
        telefono,
        fecha_inscripcion: fechaInscripcion,
        nivel,
        presenta_lesion: presentaLesion,
        tipo_lesion: tipoLesion,
        observaciones_lesion: obsLesion,
        solicita_entrenador: solicitaEntrenador,
        id_entrenador: idEntrenador ? Number(idEntrenador) : null,
        aplica_promocion: aplicaPromocion,
        id_promocion: idPromocion ? Number(idPromocion) : null,
        observaciones_promocion: obsPromo,
      }

      if (esEdicion) {
        payload.id_miembro = Number(idEdicion)
      } else {
        const fechaPago = document.getElementById('reg-fecha-pago').value
        const montoStr = document.getElementById('reg-monto').value.trim()
        const monto = Number(montoStr)

        if (!fechaPago) {
          mostrarNotificacion(
            'La fecha de pago inicial es obligatoria.',
            'error',
          )
          return
        }
        if (
          montoStr === '' ||
          !Number.isFinite(monto) ||
          Math.round(monto * 100) <= 0
        ) {
          mostrarNotificacion(
            'El monto del pago inicial debe ser un número mayor a 0.',
            'error',
          )
          return
        }

        payload.fecha_pago = fechaPago
        payload.monto = Math.round(monto * 100) / 100
        payload.metodo_pago = document.getElementById('reg-metodo-pago').value
      }

      try {
        const res = await apiFetch('api/miembros.php', {
          method: esEdicion ? 'PUT' : 'POST',
          body: payload,
        })
        mostrarNotificacion(res.message, 'exito')
        mostrarVista('vista-consulta')
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })
}

async function cargarMiembrosConsulta() {
  const q = document.getElementById('consulta-buscar').value.trim()
  const estado = document.getElementById('filtro-estado').value
  const nivel = document.getElementById('filtro-nivel').value
  const entrenador = document.getElementById('filtro-entrenador').value

  const params = new URLSearchParams()
  if (q) params.set('q', q)
  if (estado) params.set('estado', estado)
  if (nivel) params.set('nivel', nivel)
  if (entrenador) params.set('entrenador', entrenador)

  try {
    const res = await apiFetch(`api/miembros.php?${params.toString()}`)
    renderizarTablaConsulta(res.data.miembros || [])
  } catch (err) {
    mostrarNotificacion(err.message, 'error')
  }
}

function renderizarTablaConsulta(miembros) {
  const tbody = document.getElementById('tabla-miembros-body')
  const contador = document.getElementById('consulta-contador')

  contador.textContent = `Mostrando ${miembros.length} ${miembros.length === 1 ? 'miembro' : 'miembros'}`

  if (miembros.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="9" class="celda-vacia">No se encontraron miembros con los filtros actuales.</td></tr>'
    return
  }

  tbody.innerHTML = miembros
    .map((m) => {
      const esVencido = m.estado === 'VENCIDO'
      const badgeClase = esVencido ? 'badge-vencido' : 'badge-activo'
      const filaClase = esVencido ? 'fila-vencida' : ''
      const entrenadorTxt = m.entrenador_nombre
        ? escaparHtml(m.entrenador_nombre)
        : Number(m.solicita_entrenador) === 1
          ? 'Pendiente de asignar'
          : 'Sin entrenador'

      return `
                <tr class="${filaClase}">
                    <td>#${escaparHtml(m.id_miembro)}</td>
                    <td><strong>${escaparHtml(m.nombre)}</strong></td>
                    <td>${escaparHtml(m.telefono)}</td>
                    <td>${escaparHtml(m.nivel)}</td>
                    <td>${escaparHtml(formatearFechaCorta(m.ultimo_pago))}</td>
                    <td>${escaparHtml(formatearFechaCorta(m.fecha_vencimiento))}</td>
                    <td>${entrenadorTxt}</td>
                    <td><span class="badge-estado ${badgeClase}">${escaparHtml(m.estado)}</span></td>
                    <td>
                        <div class="acciones-linea">
                            <button type="button" class="btn btn-secundario btn-sm" data-editar-miembro="${m.id_miembro}">
                                Editar
                            </button>
                            <button type="button" class="btn btn-primario btn-sm" data-pagos-miembro="${m.id_miembro}">
                                Ver Pagos
                            </button>
                            <button type="button" class="btn btn-peligro-suave btn-sm"
                                data-eliminar-miembro="${m.id_miembro}"
                                data-nombre-miembro="${escaparHtml(m.nombre)}">
                                Eliminar
                            </button>
                        </div>
                    </td>
                </tr>
            `
    })
    .join('')

  tbody.querySelectorAll('[data-editar-miembro]').forEach((btn) => {
    btn.addEventListener('click', () =>
      abrirEdicionMiembro(Number(btn.dataset.editarMiembro)),
    )
  })

  tbody.querySelectorAll('[data-pagos-miembro]').forEach((btn) => {
    btn.addEventListener('click', () => {
      mostrarVista('vista-pagos')
      cargarPagosMiembro(Number(btn.dataset.pagosMiembro))
    })
  })

  tbody.querySelectorAll('[data-eliminar-miembro]').forEach((btn) => {
    btn.addEventListener('click', () =>
      abrirModalEliminarMiembro(
        Number(btn.dataset.eliminarMiembro),
        btn.dataset.nombreMiembro || '',
      ),
    )
  })
}

function abrirModalEliminarMiembro(idMiembro, nombreMiembro) {
  document.getElementById('delete-miembro-id').value = String(idMiembro)
  document.getElementById('delete-miembro-mensaje').textContent =
    `¿Estás seguro de que deseas eliminar permanentemente al miembro #${idMiembro} (${nombreMiembro})?`
  document.getElementById('modal-eliminar-miembro').classList.remove('oculto')
}

function enlazarEventosConsulta() {
  document.getElementById('consulta-buscar').addEventListener('input', () => {
    clearTimeout(estadoApp.timerBusquedaConsulta)
    estadoApp.timerBusquedaConsulta = setTimeout(cargarMiembrosConsulta, 220)
  })

  ;['filtro-estado', 'filtro-nivel', 'filtro-entrenador'].forEach((id) => {
    document
      .getElementById(id)
      .addEventListener('change', cargarMiembrosConsulta)
  })

  const modalEliminar = document.getElementById('modal-eliminar-miembro')
  const cerrarModalEliminar = () => {
    modalEliminar.classList.add('oculto')
    document.getElementById('delete-miembro-id').value = ''
  }

  document
    .getElementById('btn-cerrar-modal-eliminar-miembro')
    .addEventListener('click', cerrarModalEliminar)
  document
    .getElementById('btn-cancelar-modal-eliminar-miembro')
    .addEventListener('click', cerrarModalEliminar)

  modalEliminar.addEventListener('click', (e) => {
    if (e.target === modalEliminar) {
      cerrarModalEliminar()
    }
  })

  document
    .getElementById('btn-confirmar-eliminar-miembro')
    .addEventListener('click', async () => {
      const idMiembro = Number(
        document.getElementById('delete-miembro-id').value,
      )
      if (!idMiembro) return

      const btnConfirmar = document.getElementById(
        'btn-confirmar-eliminar-miembro',
      )
      btnConfirmar.disabled = true

      try {
        const res = await apiFetch(
          `api/miembros.php?id=${encodeURIComponent(idMiembro)}`,
          {
            method: 'DELETE',
            body: { id_miembro: idMiembro },
          },
        )
        cerrarModalEliminar()
        mostrarNotificacion(res.message, 'exito')
        await cargarMiembrosConsulta()
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      } finally {
        btnConfirmar.disabled = false
      }
    })
}

async function cargarPagosMiembro(idMiembro) {
  try {
    const res = await apiFetch(`api/pagos.php?id_miembro=${idMiembro}`)
    renderizarDetallePagos(res.data)
  } catch (err) {
    mostrarNotificacion(err.message, 'error')
  }
}

function renderizarDetallePagos(data) {
  const coincidenciasEl = document.getElementById('pagos-coincidencias')
  const detalleContenedor = document.getElementById('pagos-detalle-contenedor')

  coincidenciasEl.innerHTML = ''
  coincidenciasEl.classList.add('oculto')

  if (data.coincidencias && data.coincidencias.length > 1 && !data.miembro) {
    coincidenciasEl.classList.remove('oculto')
    data.coincidencias.forEach((c) => {
      const btn = document.createElement('button')
      btn.type = 'button'
      btn.className = 'btn btn-secundario btn-sm'
      btn.textContent = `#${c.id_miembro} · ${c.nombre} (${c.estado})`
      btn.addEventListener('click', () => cargarPagosMiembro(c.id_miembro))
      coincidenciasEl.appendChild(btn)
    })
    detalleContenedor.classList.add('oculto')
    return
  }

  const m = data.miembro
  if (!m) {
    detalleContenedor.classList.add('oculto')
    mostrarNotificacion('No se encontró ningún socio con ese criterio.', 'info')
    return
  }

  detalleContenedor.classList.remove('oculto')

  document.getElementById('pago-miembro-id').textContent = `ID #${m.id_miembro}`
  document.getElementById('pago-miembro-nombre').textContent = m.nombre
  document.getElementById('pago-miembro-telefono').textContent = m.telefono
  document.getElementById('pago-miembro-nivel').textContent = m.nivel
  document.getElementById('pago-miembro-entrenador').textContent =
    m.entrenador_nombre || 'Sin asignar'
  document.getElementById('pago-miembro-ultimo').textContent =
    formatearFechaCorta(m.ultimo_pago)
  document.getElementById('pago-miembro-vencimiento').textContent =
    formatearFechaCorta(m.fecha_vencimiento)

  const badgeEstado = document.getElementById('pago-miembro-estado')
  badgeEstado.textContent = m.estado
  badgeEstado.className = `badge-estado ${m.estado === 'ACTIVO' ? 'badge-activo' : 'badge-vencido'}`

  const promoEl = document.getElementById('pago-miembro-promocion')
  if (data.promocion_activa) {
    promoEl.textContent = `${data.promocion_activa.nombre} (${Number(data.promocion_activa.descuento_pct).toFixed(0)}% desc.)`
  } else {
    promoEl.textContent = 'Ninguna (Tarifa regular $200.00)'
  }

  document.getElementById('pago-form-id-miembro').value = m.id_miembro
  const hoy = fechaHoyIso()
  document.getElementById('pago-fecha').value = hoy
  document.getElementById('pago-vencimiento-nuevo').value = sumarDiasIso(
    hoy,
    30,
  )
  document.getElementById('pago-monto').value = Number(
    data.monto_sugerido ?? MENSUALIDAD_BASE,
  ).toFixed(2)

  const historial = data.historial || []
  document.getElementById('pagos-historial-total').textContent =
    `${historial.length} ${historial.length === 1 ? 'pago' : 'pagos'}`

  const tbody = document.getElementById('tabla-historial-pagos')
  if (historial.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="7" class="celda-vacia">Este miembro aún no tiene pagos registrados.</td></tr>'
    return
  }

  tbody.innerHTML = historial
    .map(
      (p) => `
            <tr>
                <td>#${escaparHtml(p.id_pago)}</td>
                <td>${escaparHtml(p.fecha_pago)}</td>
                <td>${escaparHtml(p.fecha_vencimiento)}</td>
                <td><strong>${escaparHtml(formatearMoneda(p.monto))}</strong></td>
                <td>${escaparHtml(p.metodo_pago)}</td>
                <td>${p.promocion_nombre ? `${escaparHtml(p.promocion_nombre)} (${Number(p.descuento_pct).toFixed(0)}%)` : 'Tarifa regular'}</td>
                <td>${escaparHtml(p.registrado_por)}</td>
            </tr>
        `,
    )
    .join('')
}

function enlazarEventosPagos() {
  document
    .getElementById('form-buscar-pago')
    .addEventListener('submit', async (e) => {
      e.preventDefault()
      const q = document.getElementById('pagos-buscar-input').value.trim()
      if (!q) return

      try {
        const res = await apiFetch(`api/pagos.php?q=${encodeURIComponent(q)}`)
        renderizarDetallePagos(res.data)
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })

  document.getElementById('pago-fecha').addEventListener('change', (e) => {
    document.getElementById('pago-vencimiento-nuevo').value = sumarDiasIso(
      e.target.value,
      30,
    )
  })

  document
    .getElementById('form-registrar-pago')
    .addEventListener('submit', async (e) => {
      e.preventDefault()
      const idMiembro = Number(
        document.getElementById('pago-form-id-miembro').value,
      )
      const fechaPago = document.getElementById('pago-fecha').value
      const montoStr = document.getElementById('pago-monto').value.trim()
      const monto = Number(montoStr)
      const metodoPago = document.getElementById('pago-metodo').value

      if (
        !idMiembro ||
        !fechaPago ||
        montoStr === '' ||
        !Number.isFinite(monto) ||
        Math.round(monto * 100) <= 0
      ) {
        mostrarNotificacion(
          'El monto debe ser mayor a 0. Verifica los datos del pago antes de guardar.',
          'error',
        )
        return
      }

      try {
        const res = await apiFetch('api/pagos.php', {
          method: 'POST',
          body: {
            id_miembro: idMiembro,
            fecha_pago: fechaPago,
            monto: Math.round(monto * 100) / 100,
            metodo_pago: metodoPago,
          },
        })
        renderizarDetallePagos(res.data)
        mostrarNotificacion(res.message, 'exito')
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })
}

async function cargarVistaLesiones() {
  document.getElementById('lesion-fecha').value = fechaHoyIso()

  try {
    const [resLes, resMiembros] = await Promise.all([
      apiFetch('api/lesiones.php'),
      apiFetch('api/miembros.php'),
    ])

    const selectM = document.getElementById('lesion-miembro-select')
    selectM.innerHTML = '<option value="">-- Seleccionar miembro --</option>'
    ;(resMiembros.data.miembros || []).forEach((m) => {
      const opt = document.createElement('option')
      opt.value = m.id_miembro
      opt.textContent = `#${m.id_miembro} · ${m.nombre}`
      selectM.appendChild(opt)
    })

    renderizarTablaLesiones(resLes.data.lesiones || [])
  } catch (err) {
    mostrarNotificacion(err.message, 'error')
  }
}

function renderizarTablaLesiones(lesiones) {
  const tbody = document.getElementById('tabla-lesiones-body')
  const contador = document.getElementById('lesiones-contador')
  contador.textContent = `${lesiones.length} ${lesiones.length === 1 ? 'activa' : 'activas'}`

  if (lesiones.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="6" class="celda-vacia">No hay lesiones activas registradas.</td></tr>'
    return
  }

  tbody.innerHTML = lesiones
    .map(
      (l) => `
            <tr>
                <td>#${escaparHtml(l.id_miembro)}</td>
                <td><strong>${escaparHtml(l.miembro_nombre)}</strong></td>
                <td>${escaparHtml(l.tipo_lesion)}</td>
                <td>${escaparHtml(l.observaciones || 'Sin observaciones')}</td>
                <td>${escaparHtml(l.fecha_registro)}</td>
                <td>
                    <div class="acciones-linea">
                        <button type="button" class="btn btn-secundario btn-sm"
                            data-editar-lesion="${l.id_lesion}"
                            data-tipo="${escaparHtml(l.tipo_lesion)}"
                            data-obs="${escaparHtml(l.observaciones || '')}">
                            Editar
                        </button>
                        <button type="button" class="btn btn-primario btn-sm" data-resolver-lesion="${l.id_lesion}">
                            Marcar Resuelta
                        </button>
                    </div>
                </td>
            </tr>
        `,
    )
    .join('')

  tbody.querySelectorAll('[data-editar-lesion]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.getElementById('edit-lesion-id').value = btn.dataset.editarLesion
      document.getElementById('edit-lesion-tipo').value = btn.dataset.tipo
      document.getElementById('edit-lesion-obs').value = btn.dataset.obs
      document.getElementById('modal-editar-lesion').classList.remove('oculto')
    })
  })

  tbody.querySelectorAll('[data-resolver-lesion]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const idLesion = Number(btn.dataset.resolverLesion)
      try {
        const res = await apiFetch('api/lesiones.php', {
          method: 'PUT',
          body: { id_lesion: idLesion, activa: 0 },
        })
        mostrarNotificacion(res.message, 'exito')
        cargarVistaLesiones()
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })
  })
}

function enlazarEventosLesiones() {
  document
    .getElementById('form-nueva-lesion')
    .addEventListener('submit', async (e) => {
      e.preventDefault()
      const idMiembro = Number(
        document.getElementById('lesion-miembro-select').value,
      )
      const tipoLesion = document.getElementById('lesion-tipo').value.trim()
      const fechaRegistro = document.getElementById('lesion-fecha').value
      const observaciones = document
        .getElementById('lesion-observaciones')
        .value.trim()

      if (!idMiembro || !tipoLesion) {
        mostrarNotificacion(
          'Selecciona un miembro e indica el tipo de lesión.',
          'error',
        )
        return
      }

      try {
        const res = await apiFetch('api/lesiones.php', {
          method: 'POST',
          body: {
            id_miembro: idMiembro,
            tipo_lesion: tipoLesion,
            fecha_registro: fechaRegistro,
            observaciones,
          },
        })
        e.target.reset()
        document.getElementById('lesion-fecha').value = fechaHoyIso()
        mostrarNotificacion(res.message, 'exito')
        cargarVistaLesiones()
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })

  const cerrarModal = () =>
    document.getElementById('modal-editar-lesion').classList.add('oculto')
  document
    .getElementById('btn-cerrar-modal-lesion')
    .addEventListener('click', cerrarModal)
  document
    .getElementById('btn-cancelar-modal-lesion')
    .addEventListener('click', cerrarModal)

  document
    .getElementById('form-editar-lesion')
    .addEventListener('submit', async (e) => {
      e.preventDefault()
      const idLesion = Number(document.getElementById('edit-lesion-id').value)
      const tipoLesion = document
        .getElementById('edit-lesion-tipo')
        .value.trim()
      const observaciones = document
        .getElementById('edit-lesion-obs')
        .value.trim()

      if (!tipoLesion) {
        mostrarNotificacion('El tipo de lesión es obligatorio.', 'error')
        return
      }

      try {
        const res = await apiFetch('api/lesiones.php', {
          method: 'PUT',
          body: { id_lesion: idLesion, tipo_lesion: tipoLesion, observaciones },
        })
        cerrarModal()
        mostrarNotificacion(res.message, 'exito')
        cargarVistaLesiones()
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })
}

function activarPestanaEntrenadores(pestana) {
  const btnAsig = document.getElementById('tab-btn-asignacion')
  const panelAsig = document.getElementById('tab-panel-asignacion')
  const btnGest = document.getElementById('tab-btn-gestion-entrenadores')
  const panelGest = document.getElementById('tab-panel-gestion-entrenadores')

  const esAdmin = estadoApp.usuario && estadoApp.usuario.rol === 'ADMIN'

  if (pestana === 'gestion' && esAdmin) {
    btnAsig.classList.remove('tab-activa')
    btnAsig.setAttribute('aria-selected', 'false')
    panelAsig.classList.add('oculto')

    btnGest.classList.add('tab-activa')
    btnGest.setAttribute('aria-selected', 'true')
    panelGest.classList.remove('oculto')
  } else {
    btnAsig.classList.add('tab-activa')
    btnAsig.setAttribute('aria-selected', 'true')
    panelAsig.classList.remove('oculto')

    btnGest.classList.remove('tab-activa')
    btnGest.setAttribute('aria-selected', 'false')
    panelGest.classList.add('oculto')
  }
}

async function cargarVistaEntrenadores() {
  aplicarPermisosRolUI()

  try {
    const res = await apiFetch('api/entrenadores.php')
    const {
      entrenadores,
      entrenadores_activos: activos,
      miembros_solicitudes: solicitudes,
    } = res.data
    estadoApp.entrenadoresActivos = activos || []

    renderizarSolicitudesEntrenadores(solicitudes || [], activos || [])

    if (estadoApp.usuario && estadoApp.usuario.rol === 'ADMIN') {
      renderizarTablaEntrenadoresAdmin(entrenadores || [])
    }
  } catch (err) {
    mostrarNotificacion(err.message, 'error')
  }
}

function renderizarSolicitudesEntrenadores(solicitudes, activos) {
  const tbody = document.getElementById('tabla-solicitudes-entrenador')
  document.getElementById('solicitudes-contador').textContent =
    `${solicitudes.length} ${solicitudes.length === 1 ? 'solicitud' : 'solicitudes'}`

  if (solicitudes.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="6" class="celda-vacia">No hay miembros que soliciten entrenador personalizado.</td></tr>'
    return
  }

  tbody.innerHTML = solicitudes
    .map((m) => {
      const opciones = [
        '<option value="">-- Pendiente / Sin asignar --</option>',
      ]
        .concat(
          activos.map((e) => {
            const selected =
              Number(m.id_entrenador) === Number(e.id_entrenador)
                ? 'selected'
                : ''
            return `<option value="${e.id_entrenador}" ${selected}>${escaparHtml(e.nombre)} (${escaparHtml(e.turno)})</option>`
          }),
        )
        .join('')

      const badgeEstado =
        m.estado === 'ACTIVO' ? 'badge-activo' : 'badge-vencido'

      return `
                <tr>
                    <td>#${escaparHtml(m.id_miembro)}</td>
                    <td><strong>${escaparHtml(m.nombre)}</strong></td>
                    <td>${escaparHtml(m.nivel)}</td>
                    <td><span class="badge-estado ${badgeEstado}">${escaparHtml(m.estado)}</span></td>
                    <td>
                        <select class="select-inline" data-select-entrenador="${m.id_miembro}">
                            ${opciones}
                        </select>
                    </td>
                    <td>
                        <button type="button" class="btn btn-primario btn-sm" data-guardar-asignacion="${m.id_miembro}">
                            Guardar
                        </button>
                    </td>
                </tr>
            `
    })
    .join('')

  tbody.querySelectorAll('[data-guardar-asignacion]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const idMiembro = Number(btn.dataset.guardarAsignacion)
      const select = tbody.querySelector(
        `[data-select-entrenador="${idMiembro}"]`,
      )
      const idEntrenador = select.value ? Number(select.value) : null

      try {
        const res = await apiFetch('api/entrenadores.php?action=asignar', {
          method: 'PUT',
          body: {
            action: 'asignar',
            id_miembro: idMiembro,
            id_entrenador: idEntrenador,
          },
        })
        mostrarNotificacion(res.message, 'exito')
        cargarVistaEntrenadores()
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })
  })
}

function renderizarTablaEntrenadoresAdmin(entrenadores) {
  const tbody = document.getElementById('tabla-entrenadores-admin')
  document.getElementById('entrenadores-contador').textContent =
    `${entrenadores.length} ${entrenadores.length === 1 ? 'entrenador' : 'entrenadores'}`

  if (entrenadores.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="7" class="celda-vacia">Sin entrenadores registrados.</td></tr>'
    return
  }

  tbody.innerHTML = entrenadores
    .map((e) => {
      const activo = Number(e.activo) === 1
      const badge = activo
        ? '<span class="badge-estado badge-activo">Activo</span>'
        : '<span class="badge-estado badge-vencido">Inactivo</span>'
      const btnClase = activo ? 'btn-peligro-suave' : 'btn-secundario'
      const btnTexto = activo ? 'Desactivar' : 'Activar'

      return `
                <tr>
                    <td><strong>${escaparHtml(e.nombre)}</strong></td>
                    <td>${escaparHtml(e.especialidad)}</td>
                    <td>${escaparHtml(e.turno)}</td>
                    <td>${escaparHtml(e.username || '--')}</td>
                    <td>${escaparHtml(e.miembros_asignados)}</td>
                    <td>${badge}</td>
                    <td>
                        <button type="button" class="btn ${btnClase} btn-sm"
                            data-toggle-entrenador="${e.id_entrenador}"
                            data-nuevo-estado="${activo ? 0 : 1}">
                            ${btnTexto}
                        </button>
                    </td>
                </tr>
            `
    })
    .join('')

  tbody.querySelectorAll('[data-toggle-entrenador]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const idEntrenador = Number(btn.dataset.toggleEntrenador)
      const activo = Number(btn.dataset.nuevoEstado)

      try {
        const res = await apiFetch('api/entrenadores.php', {
          method: 'PUT',
          body: { action: 'gestionar', id_entrenador: idEntrenador, activo },
        })
        mostrarNotificacion(res.message, 'exito')
        cargarVistaEntrenadores()
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })
  })
}

function enlazarEventosEntrenadores() {
  document
    .getElementById('tab-btn-asignacion')
    .addEventListener('click', () => {
      activarPestanaEntrenadores('asignacion')
    })

  document
    .getElementById('tab-btn-gestion-entrenadores')
    .addEventListener('click', () => {
      activarPestanaEntrenadores('gestion')
    })

  document
    .getElementById('form-nuevo-entrenador')
    .addEventListener('submit', async (e) => {
      e.preventDefault()
      const nombre = document.getElementById('ent-nombre').value.trim()
      const especialidad = document
        .getElementById('ent-especialidad')
        .value.trim()
      const turno = document.getElementById('ent-turno').value
      const username = document.getElementById('ent-username').value.trim()
      const password = document.getElementById('ent-password').value

      if (!nombre || !especialidad || !username || password.length < 6) {
        mostrarNotificacion(
          'Completa todos los campos (contraseña mínima de 6 caracteres).',
          'error',
        )
        return
      }

      try {
        const res = await apiFetch('api/entrenadores.php', {
          method: 'POST',
          body: { nombre, especialidad, turno, username, password },
        })
        e.target.reset()
        mostrarNotificacion(res.message, 'exito')
        cargarVistaEntrenadores()
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })
}

async function cargarVistaPromociones() {
  try {
    const [resPromos, resMiembros] = await Promise.all([
      apiFetch('api/promociones.php'),
      apiFetch('api/miembros.php'),
    ])

    estadoApp.catalogoPromociones = resPromos.data.catalogo || []
    estadoApp.miembrosResumen = resMiembros.data.miembros || []

    const selectMiembro = document.getElementById('promo-miembro-select')
    const seleccionPrevia = selectMiembro.value
    selectMiembro.innerHTML =
      '<option value="">-- Seleccionar miembro --</option>'
    estadoApp.miembrosResumen.forEach((m) => {
      const opt = document.createElement('option')
      opt.value = m.id_miembro
      opt.textContent = `#${m.id_miembro} · ${m.nombre} (${m.estado})`
      selectMiembro.appendChild(opt)
    })
    if (seleccionPrevia) {
      selectMiembro.value = seleccionPrevia
    }

    const selectTipo = document.getElementById('promo-tipo-select')
    selectTipo.innerHTML =
      '<option value="">-- Seleccionar promoción --</option>'
    estadoApp.catalogoPromociones.forEach((p) => {
      const opt = document.createElement('option')
      opt.value = p.id_promocion
      opt.dataset.descuento = p.descuento_pct
      opt.textContent = `${p.nombre} (${Number(p.descuento_pct).toFixed(0)}% de descuento)`
      selectTipo.appendChild(opt)
    })

    renderizarTablaPromocionesActivas(
      resPromos.data.miembros_con_promocion || [],
    )
    actualizarVistaPreviaPromocion()
  } catch (err) {
    mostrarNotificacion(err.message, 'error')
  }
}

function renderizarTablaPromocionesActivas(asignados) {
  const tbody = document.getElementById('tabla-miembros-promociones')
  document.getElementById('promos-activas-contador').textContent =
    `${asignados.length} ${asignados.length === 1 ? 'miembro' : 'miembros'}`

  if (asignados.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="8" class="celda-vacia">Ningún miembro tiene promoción activa actualmente.</td></tr>'
    return
  }

  tbody.innerHTML = asignados
    .map(
      (row) => `
            <tr>
                <td>#${escaparHtml(row.id_miembro)}</td>
                <td><strong>${escaparHtml(row.miembro_nombre)}</strong></td>
                <td>${escaparHtml(row.promocion_nombre)}</td>
                <td>${Number(row.descuento_pct).toFixed(0)}%</td>
                <td><strong>${escaparHtml(formatearMoneda(row.monto_mensual))}</strong></td>
                <td>${escaparHtml(row.observaciones || 'Sin observaciones')}</td>
                <td>${escaparHtml(row.fecha_asignacion)}</td>
                <td>
                    <button type="button" class="btn btn-secundario btn-sm" data-seleccionar-promo-miembro="${row.id_miembro}">
                        Editar
                    </button>
                </td>
            </tr>
        `,
    )
    .join('')

  tbody.querySelectorAll('[data-seleccionar-promo-miembro]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const select = document.getElementById('promo-miembro-select')
      select.value = btn.dataset.seleccionarPromoMiembro
      select.dispatchEvent(new Event('change'))
    })
  })
}

function actualizarVistaPreviaPromocion() {
  const aplica =
    document.querySelector('input[name="promo_aplica"]:checked')?.value === '1'
  const selectTipo = document.getElementById('promo-tipo-select')
  const obsInput = document.getElementById('promo-observaciones')
  const preview = document.getElementById('promo-preview-monto')

  selectTipo.disabled = !aplica
  obsInput.disabled = !aplica

  let descuento = 0
  if (aplica && selectTipo.value) {
    const opt = selectTipo.options[selectTipo.selectedIndex]
    descuento = Number(opt?.dataset?.descuento || 0)
  }

  const calculado = MENSUALIDAD_BASE * (1 - descuento / 100)
  preview.textContent = `${formatearMoneda(calculado)} MXN`
}

function enlazarEventosPromociones() {
  document
    .getElementById('promo-miembro-select')
    .addEventListener('change', async (e) => {
      const idMiembro = Number(e.target.value)
      const estadoEl = document.getElementById('promo-estado-actual')

      if (!idMiembro) {
        estadoEl.textContent =
          'Selecciona un socio para revisar su promoción actual.'
        return
      }

      try {
        const res = await apiFetch(
          `api/promociones.php?id_miembro=${idMiembro}`,
        )
        const activa = res.data.promocion_activa
        if (activa) {
          estadoEl.textContent = `Promoción activa actual: ${activa.nombre} (${Number(activa.descuento_pct).toFixed(0)}%).`
          document.querySelector(
            'input[name="promo_aplica"][value="1"]',
          ).checked = true
          document.getElementById('promo-tipo-select').value = String(
            activa.id_promocion,
          )
          document.getElementById('promo-observaciones').value =
            activa.observaciones || ''
        } else {
          estadoEl.textContent =
            'Actualmente sin promoción activa (tarifa regular $200.00).'
          document.querySelector(
            'input[name="promo_aplica"][value="1"]',
          ).checked = true
          document.getElementById('promo-tipo-select').value = ''
          document.getElementById('promo-observaciones').value = ''
        }
        actualizarVistaPreviaPromocion()
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })

  document.querySelectorAll('input[name="promo_aplica"]').forEach((r) => {
    r.addEventListener('change', actualizarVistaPreviaPromocion)
  })
  document
    .getElementById('promo-tipo-select')
    .addEventListener('change', actualizarVistaPreviaPromocion)

  document
    .getElementById('form-asignar-promocion')
    .addEventListener('submit', async (e) => {
      e.preventDefault()
      const idMiembro = Number(
        document.getElementById('promo-miembro-select').value,
      )
      const aplica =
        document.querySelector('input[name="promo_aplica"]:checked')?.value ===
        '1'
      const idPromocion = aplica
        ? Number(document.getElementById('promo-tipo-select').value)
        : null
      const observaciones = document
        .getElementById('promo-observaciones')
        .value.trim()

      if (!idMiembro) {
        mostrarNotificacion('Selecciona un miembro.', 'error')
        return
      }
      if (aplica && !idPromocion) {
        mostrarNotificacion('Selecciona un tipo de promoción.', 'error')
        return
      }

      try {
        const res = await apiFetch('api/promociones.php', {
          method: 'POST',
          body: {
            id_miembro: idMiembro,
            aplica_promocion: aplica,
            id_promocion: idPromocion,
            observaciones,
          },
        })
        mostrarNotificacion(res.message, 'exito')
        await cargarVistaPromociones()
        document
          .getElementById('promo-miembro-select')
          .dispatchEvent(new Event('change'))
      } catch (err) {
        mostrarNotificacion(err.message, 'error')
      }
    })
}
