let ventas = [];
let ingresoTotal = 0;
let equiposInventario = [];
let marcaSeleccionada = '';
let coloresMarcasBD = {};
let listaMarcasBD = [];
let contextoStockImei = null;

const NOMBRES_TIENDAS = {
    stock_cab1: 'QHATU',
    stock_cab2: 'CAB',
    stock_modelo: 'MODELO'
};

function obtenerMarcaPrincipal(texto) {
    if (!texto) return "OTROS";
    let marcaLimpia = texto.trim().split(/\s+/)[0].toUpperCase();
    if (marcaLimpia === 'RETMI') marcaLimpia = 'REDMI';
    return marcaLimpia;
}

function escaparHtml(texto) {
    return String(texto ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

// 🚀 Nueva función de arranque para cargar TODO desde la BD
async function inicializarApp() {
    await cargarMarcasBD();
    await cargarEquipos();
}

async function cargarMarcasBD() {
    try {
        const response = await fetch('api_marcas_obtener.php', { cache: 'no-store' });
        const data = await response.json();
        coloresMarcasBD = {};
        listaMarcasBD = [];
        data.forEach(m => {
            coloresMarcasBD[m.nombre] = m.color;
            listaMarcasBD.push(m.nombre);
        });
        actualizarSelectMarcas();
    } catch (e) {
        console.error("Error al cargar marcas", e);
    }
}

function actualizarSelectMarcas() {
    const select = document.getElementById('n-marca');
    if(!select) return;
    select.innerHTML = '<option value="">-- Escoge la Marca --</option>';
    
    const marcasFinales = [...new Set([...listaMarcasBD, 'HONOR', 'INFINIX', 'IPHONE', 'MOTOROLA', 'NEO', 'POCO', 'REDMI', 'SAMSUNG', 'ZTE'])].sort();
    
    marcasFinales.forEach(marca => {
        select.innerHTML += `<option value="${marca}">${marca}</option>`;
    });
}

async function cargarEquipos() {
    try {
        const response = await fetch('api_obtener.php', { cache: 'no-store' });
        if (!response.ok) throw new Error(`Error: ${response.status}`);
        
        equiposInventario = await response.json();
        equiposInventario.sort((a, b) => a.precio - b.precio);
        renderizarMarcas();
        if (marcaSeleccionada) {
            renderizarModelos(equiposInventario.filter(e => obtenerMarcaPrincipal(e.marca) === marcaSeleccionada));
        }
    } catch (error) {
        console.error("Error al cargar:", error);
        alert("No se pudieron cargar los equipos.");
    }
}

function renderizarMarcas() {
    const contenedorMarcas = document.getElementById('brand-list');
    if(!contenedorMarcas) return; 
    contenedorMarcas.innerHTML = '';

    const marcasUnicas = [...new Set([...equiposInventario.map(e => obtenerMarcaPrincipal(e.marca)), ...listaMarcasBD])].sort();

    const coloresDefecto = {
        'HONOR': '#0ea5e9', 'INFINIX': '#22c55e', 'IPHONE': '#ef4444',
        'MOTOROLA': '#3b82f6', 'POCO': '#eab308', 'REDMI': '#ea580c',
        'SAMSUNG': '#1d4ed8', 'ZTE': '#06b6d4', 'NEO': '#475569'
    };

    marcasUnicas.forEach(marca => {
        const btn = document.createElement('button');
        btn.className = 'brand-btn';
        btn.innerText = marca;
        
        const colorBase = coloresMarcasBD[marca] || coloresDefecto[marca] || '#94a3b8'; 
        btn.style.backgroundColor = colorBase;

        if(marca === 'POCO' || colorBase === '#eab308') {
            btn.style.textShadow = 'none';
            btn.style.color = '#1e293b';
        }
        
        btn.onclick = () => {
            marcaSeleccionada = marca;
            document.getElementById('seccion-marcas').style.display = 'none';
            document.getElementById('seccion-modelos').style.display = 'block';
            
            const tituloModulo = document.getElementById('titulo-marca');
            tituloModulo.innerText = marca;
            tituloModulo.style.color = colorBase; 
            
            const modelosFiltrados = equiposInventario.filter(e => obtenerMarcaPrincipal(e.marca) === marca);
            renderizarModelos(modelosFiltrados);
        };
        contenedorMarcas.appendChild(btn);
    });
}

function volverAMarcas() {
    marcaSeleccionada = '';
    document.getElementById('seccion-modelos').style.display = 'none';
    document.getElementById('seccion-marcas').style.display = 'block';
}

function renderizarModelos(listaEquipos) {
    const contenedor = document.getElementById('grid-equipos');
    contenedor.innerHTML = ''; 

    if(listaEquipos.length === 0) {
        contenedor.innerHTML = '<p style="text-align:center; padding: 20px; font-weight: bold; color: #666;">Aún no hay equipos de esta marca en el stock.</p>';
        return;
    }

    listaEquipos.forEach(equipo => {
        const imeisDisponibles = Array.isArray(equipo.imeis_disponibles) ? equipo.imeis_disponibles : [];
        let s_cab1 = parseInt(equipo.stock_cab1) || 0;
        let s_cab2 = parseInt(equipo.stock_cab2) || 0;
        let s_modelo = parseInt(equipo.stock_modelo) || 0;
        let p_credito = parseFloat(equipo.precioCredito) || 0; 
        
        let stockTotal = s_cab1 + s_cab2 + s_modelo;
        const colorTitulo = stockTotal > 0 ? '#27ae60' : '#e74c3c'; 

        const listaImeisHtml = imeisDisponibles.length > 0
            ? imeisDisponibles.map(item => `<li style="font-family: monospace; font-size: 0.78rem; padding: 2px 0;">${escaparHtml(item.imei)} <span style="color:#555;">(${NOMBRES_TIENDAS[item.tienda] || item.tienda})</span></li>`).join('')
            : '<li style="color:#999; font-size: 0.8rem;">Sin unidades en stock</li>';
        
        const card = document.createElement('div');
        card.className = 'card-modelo';
        
        card.innerHTML = `
            <div class="model-header" style="display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #f1f1f1; padding-bottom: 10px; margin-bottom: 10px;">
                <div>
                    <h2 style="color: ${colorTitulo}; margin: 0; font-size: 1.3rem; font-weight: 800;">
                        ${escaparHtml(equipo.nombre)}
                    </h2>
                    <span style="font-size: 0.8rem; color: #888;">${escaparHtml(equipo.rom)} / ${escaparHtml(equipo.ram)}GB · ${stockTotal} disp.</span>
                </div>
                <button onclick="eliminarEquipo('${equipo.id}')" style="background: #e74c3c; color: white; border: none; border-radius: 6px; padding: 6px 10px; font-size: 0.8rem; cursor: pointer; font-weight: bold; box-shadow: 0 2px 4px rgba(231, 76, 60, 0.3);" title="Eliminar este equipo por completo">
                    🗑️ Borrar
                </button>
            </div>

            <div style="background: #f8f9fa; border-radius: 10px; padding: 10px; margin-bottom: 12px; border: 1px solid #ddd;">
                <p style="margin: 0 0 10px 0; font-size: 0.8rem; font-weight: bold; color: #666; text-transform: uppercase; text-align: center;">Stock por Tienda</p>
                
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <span style="font-weight: bold; color: #333; font-size: 0.95rem;">🏢 QHATU</span>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <button onclick="modificarStock('${equipo.id}', 'stock_cab1', -1)" style="color: #e74c3c; width: 28px; height: 28px; border: none; border-radius: 5px; font-weight: bold; cursor:pointer; background: white; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">-</button>
                        <span style="font-size: 1rem; font-weight: bold; width: 20px; text-align: center;">${s_cab1}</span>
                        <button onclick="modificarStock('${equipo.id}', 'stock_cab1', 1)" style="color: #27ae60; width: 28px; height: 28px; border: none; border-radius: 5px; font-weight: bold; cursor:pointer; background: white; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">+</button>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <span style="font-weight: bold; color: #333; font-size: 0.95rem;">🏢 CAB</span>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <button onclick="modificarStock('${equipo.id}', 'stock_cab2', -1)" style="color: #e74c3c; width: 28px; height: 28px; border: none; border-radius: 5px; font-weight: bold; cursor:pointer; background: white; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">-</button>
                        <span style="font-size: 1rem; font-weight: bold; width: 20px; text-align: center;">${s_cab2}</span>
                        <button onclick="modificarStock('${equipo.id}', 'stock_cab2', 1)" style="color: #27ae60; width: 28px; height: 28px; border: none; border-radius: 5px; font-weight: bold; cursor:pointer; background: white; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">+</button>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <span style="font-weight: bold; color: #333; font-size: 0.95rem;">🏪 MODELO</span>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <button onclick="modificarStock('${equipo.id}', 'stock_modelo', -1)" style="color: #e74c3c; width: 28px; height: 28px; border: none; border-radius: 5px; font-weight: bold; cursor:pointer; background: white; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">-</button>
                        <span style="font-size: 1rem; font-weight: bold; width: 20px; text-align: center;">${s_modelo}</span>
                        <button onclick="modificarStock('${equipo.id}', 'stock_modelo', 1)" style="color: #27ae60; width: 28px; height: 28px; border: none; border-radius: 5px; font-weight: bold; cursor:pointer; background: white; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">+</button>
                    </div>
                </div>

                <details style="margin-top: 10px; border-top: 1px solid #e5e7eb; padding-top: 8px;">
                    <summary style="cursor: pointer; font-size: 0.8rem; font-weight: bold; color: #004a99;">📋 Ver IMEIs disponibles (${imeisDisponibles.length})</summary>
                    <ul style="margin: 6px 0 0 0; padding-left: 16px; max-height: 110px; overflow-y: auto;">
                        ${listaImeisHtml}
                    </ul>
                </details>
            </div>

            <div style="background: #fdfdfd; padding: 10px; border-radius: 10px; border: 1px dashed #ccc; margin-bottom: 10px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 8px; align-items: center;">
                    <label style="color: #555; font-size: 0.85rem;">Costo:</label>
                    <div>S/ <input type="number" id="costo-${equipo.id}" value="${equipo.precioCompra}" style="width: 60px; text-align:right; border: 1px solid #ccc; border-radius: 5px; font-size: 0.9rem;"></div>
                </div>
                
                <div style="display: flex; justify-content: space-between; margin-bottom: 8px; align-items: center;">
                    <label style="color: #004a99; font-weight: bold; font-size: 0.85rem;">Venta Contado:</label>
                    <div>S/ <input type="number" id="precio-${equipo.id}" value="${equipo.precio}" style="width: 60px; text-align:right; border: 1px solid #bbd6f8; background: #eef5ff; color: #004a99; border-radius: 5px; font-weight: bold; font-size: 0.9rem;"></div>
                </div>

                <div style="display: flex; justify-content: space-between; margin-bottom: 8px; align-items: center;">
                    <label style="color: #e67e22; font-weight: bold; font-size: 0.85rem;">Venta Crédito:</label>
                    <div>S/ <input type="number" id="preciocredito-${equipo.id}" value="${p_credito}" style="width: 60px; text-align:right; border: 1px solid #f8c471; background: #fdf2e9; color: #d35400; border-radius: 5px; font-weight: bold; font-size: 0.9rem;"></div>
                </div>
                
                <button onclick="guardarPrecios('${equipo.id}')" style="background: #3498db; color: white; border: none; padding: 8px; border-radius: 5px; cursor: pointer; width: 100%; font-size: 0.85rem; margin-top: 5px;">
                    💾 Guardar Precios
                </button>
            </div>

            <button class="btn-registrar" onclick="registrarVenta('${equipo.id}')" style="width: 100%; padding: 12px; border: none; border-radius: 8px; background: #2ecc71; color: white; font-weight: bold; cursor: pointer; font-size: 1rem;">
                Registrar Venta
            </button>
        `;
        contenedor.appendChild(card);
    });
}

async function eliminarEquipo(idEquipo) {
    const confirmacion = confirm("⚠️ ¿Estás totalmente seguro de que quieres ELIMINAR este equipo de la base de datos? Esta acción no se puede deshacer.");
    if (!confirmacion) return;

    try {
        const response = await fetch('api_eliminar.php', {
            method: 'POST',
            body: JSON.stringify({ id: idEquipo })
        });
        const res = await response.json();
        
        if(res.success) {
            alert("🗑️ Equipo eliminado con éxito.");
            await cargarEquipos();
            if(marcaSeleccionada) {
                volverAMarcas();
            }
        } else {
            alert("Hubo un problema al eliminar el equipo.");
        }
    } catch(e) { 
        alert("Error de conexión al intentar eliminar."); 
    }
}

async function guardarPrecios(id) {
    const nuevoCosto = parseFloat(document.getElementById(`costo-${id}`).value);
    const nuevoPrecio = parseFloat(document.getElementById(`precio-${id}`).value);
    const nuevoPrecioCredito = parseFloat(document.getElementById(`preciocredito-${id}`).value) || 0;

    if (isNaN(nuevoCosto) || isNaN(nuevoPrecio)) return alert("Ingresa precios válidos.");

    try {
        const response = await fetch('api_actualizar_precios.php', {
            method: 'POST',
            body: JSON.stringify({ id: id, precio_compra: nuevoCosto, precio_venta: nuevoPrecio, precio_credito: nuevoPrecioCredito })
        });
        const res = await response.json();
        if(res.success) {
            const equipo = equiposInventario.find(e => e.id == id);
            equipo.precioCompra = nuevoCosto;
            equipo.precio = nuevoPrecio;
            equipo.precioCredito = nuevoPrecioCredito;
            
            equiposInventario.sort((a, b) => a.precio - b.precio);
            
            if (marcaSeleccionada) {
                renderizarModelos(equiposInventario.filter(e => obtenerMarcaPrincipal(e.marca) === marcaSeleccionada));
            }
            alert("✅ Precios guardados permanentemente.");
        }
    } catch (e) { alert("Error de conexión al guardar."); }
}

function modificarStock(id, columnaTienda, cambio) {
    const equipo = equiposInventario.find(e => String(e.id) === String(id));
    if (!equipo) return;
    const nombreTienda = NOMBRES_TIENDAS[columnaTienda] || columnaTienda;

    if (cambio > 0) {
        contextoStockImei = { id: equipo.id, columna: columnaTienda };
        document.getElementById('titulo-imei-mas').textContent = `${equipo.marca} ${equipo.nombre} · ${nombreTienda}`;
        const input = document.getElementById('input-imei-mas');
        input.value = '';
        document.getElementById('modal-imei-mas').style.display = 'flex';
        input.focus();
    } else {
        const disponiblesTienda = (equipo.imeis_disponibles || []).filter(item => item.tienda === columnaTienda);
        if (disponiblesTienda.length === 0) return;

        contextoStockImei = { id: equipo.id, columna: columnaTienda };
        document.getElementById('titulo-imei-menos').textContent = `Selecciona el IMEI a retirar de ${nombreTienda} (${equipo.nombre})`;
        const select = document.getElementById('select-imei-menos');
        select.innerHTML = '';
        let contadorAntiguos = 0;
        disponiblesTienda.forEach(item => {
            const opt = document.createElement('option');
            opt.value = item.id;
            if (item.imei === '000000000000000') {
                contadorAntiguos += 1;
                opt.textContent = `${item.imei} (Stock antiguo #${contadorAntiguos})`;
            } else {
                opt.textContent = item.imei;
            }
            select.appendChild(opt);
        });
        document.getElementById('modal-imei-menos').style.display = 'flex';
    }
}

function cerrarModalImeiMas() {
    document.getElementById('modal-imei-mas').style.display = 'none';
    contextoStockImei = null;
}

function cerrarModalImeiMenos() {
    document.getElementById('modal-imei-menos').style.display = 'none';
    contextoStockImei = null;
}

async function confirmarSumarImei() {
    if (!contextoStockImei) return;
    const imei = document.getElementById('input-imei-mas').value.trim();
    if (!/^[0-9]{15}$/.test(imei) || imei === '000000000000000') {
        alert('Ingresa un IMEI válido de exactamente 15 dígitos (no puede ser 000000000000000).');
        return;
    }

    try {
        const response = await fetch('api_stock.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                accion: 'agregar',
                id: contextoStockImei.id,
                columna: contextoStockImei.columna,
                imei: imei
            })
        });
        const res = await response.json();
        if (!response.ok || !res.success) {
            alert(res.error || 'No se pudo agregar el IMEI.');
            return;
        }
        cerrarModalImeiMas();
        await cargarEquipos();
    } catch (e) {
        alert('Error de conexión al agregar stock.');
    }
}

async function confirmarRestarImei() {
    if (!contextoStockImei) return;
    const imeiId = document.getElementById('select-imei-menos').value;
    if (!imeiId) return;

    try {
        const response = await fetch('api_stock.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                accion: 'quitar',
                id: contextoStockImei.id,
                columna: contextoStockImei.columna,
                imei_id: imeiId
            })
        });
        const res = await response.json();
        if (!response.ok || !res.success) {
            alert(res.error || 'No se pudo retirar el IMEI.');
            return;
        }
        cerrarModalImeiMenos();
        await cargarEquipos();
    } catch (e) {
        alert('Error de conexión al retirar stock.');
    }
}

function registrarVenta(idEquipo) {
    window.location.href = 'subir_venta.php?equipo=' + encodeURIComponent(idEquipo);
}

function filtrarEquipos() {
    const buscador = document.getElementById('buscador');
    if (!buscador) return;
    const textoBuscado = buscador.value.toLowerCase();
    if(textoBuscado.length > 0) {
        document.querySelectorAll('.brand-btn').forEach(b => b.classList.remove('active'));
        marcaSeleccionada = '';
    }
    const filtrados = equiposInventario.filter(equipo => {
        const coincideImei = (equipo.imeis_disponibles || []).some(item => item.imei.toLowerCase().includes(textoBuscado));
        return equipo.nombre.toLowerCase().includes(textoBuscado) ||
            equipo.marca.toLowerCase().includes(textoBuscado) ||
            String(equipo.imei || '').toLowerCase().includes(textoBuscado) ||
            coincideImei;
    });
    renderizarModelos(filtrados);
}

// === FUNCIONES DE LOS MODALES ===
function abrirModal() { document.getElementById('modal-agregar').style.display = 'flex'; }
function cerrarModal() { document.getElementById('modal-agregar').style.display = 'none'; }
function abrirModalMarca() { document.getElementById('modal-marca').style.display = 'flex'; }
function cerrarModalMarca() { document.getElementById('modal-marca').style.display = 'none'; }

async function guardarNuevaMarca() {
    const nombre = document.getElementById('n-nueva-marca').value.trim().toUpperCase();
    const color = document.getElementById('n-color-marca').value;

    if(!nombre) return alert("Por favor, ingresa un nombre para la marca.");

    try {
        const response = await fetch('api_marcas_guardar.php', {
            method: 'POST',
            body: JSON.stringify({ nombre: nombre, color: color })
        });
        const res = await response.json();
        if(res.success) {
            alert("🎨 ¡Marca y color guardados con éxito!");
            cerrarModalMarca();
            document.getElementById('n-nueva-marca').value = '';
            await inicializarApp();
        } else {
            alert("Error al intentar guardar la marca.");
        }
    } catch (e) { alert("Error de conexión al guardar la marca."); }
}

async function guardarNuevoEquipo() {
    const marca = document.getElementById('n-marca').value.trim().toUpperCase();
    const nombre = document.getElementById('n-nombre').value.trim();
    const imei = document.getElementById('n-imei').value.trim();
    const tiendaInicial = document.getElementById('n-tienda').value;

    if (!marca || !nombre) {
        alert("Selecciona la marca e ingresa el modelo del equipo.");
        return;
    }

    if (imei !== '') {
        if (!/^[0-9]{15}$/.test(imei) || imei === '000000000000000') {
            alert("El IMEI debe tener 15 dígitos válidos (no puede ser 000000000000000).");
            return;
        }
        if (!tiendaInicial) {
            alert("Selecciona la tienda inicial donde ingresa ese IMEI.");
            return;
        }
    }

    const nuevoEquipo = {
        marca: marca,
        nombre: nombre,
        imei: imei,
        tienda_inicial: tiendaInicial,
        rom: document.getElementById('n-rom').value.trim(),
        ram: document.getElementById('n-ram').value.trim(),
        precioCompra: parseFloat(document.getElementById('n-precio-compra').value) || 0,
        precio: parseFloat(document.getElementById('n-precio').value) || 0,
        precioCredito: parseFloat(document.getElementById('n-precio-credito').value) || 0
    };
    
    try {
        const response = await fetch('api_agregar.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(nuevoEquipo)
        });
        const res = await response.json();
        if(response.ok && res.success) { 
            cerrarModal();
            document.getElementById('n-nombre').value = '';
            document.getElementById('n-imei').value = '';
            document.getElementById('n-tienda').value = '';
            document.getElementById('n-rom').value = '';
            document.getElementById('n-ram').value = '';
            document.getElementById('n-precio-compra').value = '';
            document.getElementById('n-precio').value = '';
            document.getElementById('n-precio-credito').value = '';
            await cargarEquipos(); 
            alert("Equipo agregado exitosamente.");
        } else {
            alert(res.error || "No se pudo agregar el equipo.");
        }
    } catch (e) { alert("Error al agregar equipo."); }
}

async function descargarHistorialEquipos() {
    try {
        const response = await fetch('api_historial_equipos.php', { cache: 'no-store' });
        const data = await response.json();
        if (!response.ok || !data.success) {
            alert(data.error || 'No se pudo obtener el historial de equipos.');
            return;
        }
        const historial = data.historial || [];
        if (historial.length === 0) {
            alert('Todavía no hay equipos registrados en el historial.');
            return;
        }

        const estadosTexto = {
            disponible: 'Disponible',
            vendido: 'Vendido',
            baja: 'Baja manual'
        };

        const encabezados = [
            'ID', 'FECHA SUBIDA', 'MARCA', 'MODELO', 'ROM', 'RAM',
            'IMEI', 'TIENDA', 'ESTADO', 'VENDEDOR', 'FECHA SALIDA / VENTA'
        ];
        const filas = [encabezados];

        historial.forEach(item => {
            const fechaSalida = item.estado === 'vendido'
                ? (item.fecha_venta || item.actualizado_en || '')
                : (item.estado === 'baja' ? (item.actualizado_en || '') : '---');
            filas.push([
                item.id,
                item.fecha_subida || '',
                obtenerMarcaPrincipal(item.marca),
                item.modelo || '',
                item.rom || '',
                item.ram || '',
                String(item.imei || ''),
                NOMBRES_TIENDAS[item.tienda] || item.tienda || '',
                estadosTexto[item.estado] || item.estado,
                item.vendedor || '---',
                fechaSalida
            ]);
        });

        const worksheet = XLSX.utils.aoa_to_sheet(filas);
        worksheet['!cols'] = [
            { wch: 8 }, { wch: 20 }, { wch: 14 }, { wch: 24 }, { wch: 10 }, { wch: 10 },
            { wch: 20 }, { wch: 12 }, { wch: 14 }, { wch: 15 }, { wch: 20 }
        ];

        const rango = XLSX.utils.decode_range(worksheet['!ref']);
        for (let R = rango.s.r; R <= rango.e.r; ++R) {
            for (let C = rango.s.c; C <= rango.e.c; ++C) {
                const ref = XLSX.utils.encode_cell({ r: R, c: C });
                const celda = worksheet[ref];
                if (!celda) continue;

                if (R === 0) {
                    celda.s = {
                        font: { bold: true, color: { rgb: 'FFFFFF' } },
                        fill: { fgColor: { rgb: '004A99' } },
                        alignment: { horizontal: 'center', vertical: 'center' }
                    };
                } else {
                    if (C === 6) {
                        celda.t = 's';
                        celda.z = '@';
                    }
                    celda.s = { alignment: { horizontal: 'center', vertical: 'center' } };
                    if (C === 8) {
                        const val = String(celda.v);
                        if (val === 'Disponible') celda.s.font = { color: { rgb: '198754' }, bold: true };
                        else if (val === 'Vendido') celda.s.font = { color: { rgb: '004A99' }, bold: true };
                        else celda.s.font = { color: { rgb: 'DC3545' }, bold: true };
                    }
                }
            }
        }

        const workbook = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(workbook, worksheet, 'Historial_Equipos');
        const hoy = new Date().toISOString().slice(0, 10);
        XLSX.writeFile(workbook, `Historial_Equipos_${hoy}.xlsx`);
    } catch (e) {
        alert('Error de conexión al descargar el historial de equipos.');
    }
}

function descargarInventario() {
    if (equiposInventario.length === 0) return alert("No hay equipos para exportar.");

    const inventarioOrdenado = [...equiposInventario].sort((a, b) => {
        const marcaA = obtenerMarcaPrincipal(a.marca);
        const marcaB = obtenerMarcaPrincipal(b.marca);
        if (marcaA < marcaB) return -1;
        if (marcaA > marcaB) return 1;
        if (a.nombre < b.nombre) return -1;
        if (a.nombre > b.nombre) return 1;
        return 0;
    });

    const encabezados = ["MARCA", "MODELO", "ROM", "RAM", "PRECIO CONTADO", "PRECIO CRÉDITO", "QHATU", "CAB", "MODELO"];
    let dataExcel = [encabezados];

    inventarioOrdenado.forEach(equipo => {
        dataExcel.push([
            obtenerMarcaPrincipal(equipo.marca), 
            equipo.nombre, 
            equipo.rom, 
            equipo.ram, 
            `S/ ${equipo.precio}`, 
            `S/ ${equipo.precioCredito || 0}`, 
            equipo.stock_cab1 || 0, 
            equipo.stock_cab2 || 0, 
            equipo.stock_modelo || 0
        ]);
    });

    const worksheet = XLSX.utils.aoa_to_sheet(dataExcel);

    worksheet['!cols'] = [
        { wch: 15 }, { wch: 25 }, { wch: 10 }, { wch: 10 }, 
        { wch: 18 }, { wch: 18 }, { wch: 10 }, { wch: 10 }, { wch: 10 } 
    ];

    const rango = XLSX.utils.decode_range(worksheet['!ref']);
    for (let R = rango.s.r; R <= rango.e.r; ++R) {
        for (let C = rango.s.c; C <= rango.e.c; ++C) {
            const celda = worksheet[XLSX.utils.encode_cell({ r: R, c: C })];
            if (!celda) continue;

            if (R === 0) {
                celda.s = {
                    font: { bold: true, color: { rgb: "FFFFFF" } },
                    fill: { fgColor: { rgb: "004A99" } },
                    alignment: { horizontal: "center", vertical: "center" }
                };
            } else {
                celda.s = { alignment: { horizontal: "center", vertical: "center" } };
                if(C === 4) celda.s.font = { color: { rgb: "004A99" }, bold: true }; 
                if(C === 5) celda.s.font = { color: { rgb: "D35400" }, bold: true }; 
            }
        }
    }

    const workbook = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(workbook, worksheet, "Inventario_General");
    XLSX.writeFile(workbook, `Reporte_Inventario_Imprimir.xlsx`);
}

// 🚀 ARRANCAMOS EL SISTEMA
inicializarApp();
