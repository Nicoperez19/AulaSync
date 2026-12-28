let activeTabOcupacion = 'todos';
let activeMainTab = 'ocupacion';
let statusClasesChartInstance = null;
let escuelasChartInstance = null;
window.carouselAutoplayInterval = null;

document.addEventListener('DOMContentLoaded', function() {
    const configEl = document.getElementById('dashboard-config');
    if (configEl) {
        window.DashboardConfig = {
            horariosActualRoute: configEl.dataset.horariosActualRoute,
            ocupacionDatosRoute: configEl.dataset.ocupacionDatosRoute,
            statusClasesRoute: configEl.dataset.statusClasesRoute,
            controlDocenteRoute: configEl.dataset.controlDocenteRoute || '/clases-no-realizadas',
            horariosModulos: JSON.parse(configEl.dataset.horariosModulos)
        };
    }

    if (window.DashboardConfig) {
        window.horariosModulos = window.DashboardConfig.horariosModulos;
    }

    cargarHorarioActual();
    cargarOcupacionGrid(activeTabOcupacion);
    cargarStatusClases('hoy');

    setInterval(function() {
        if (document.hidden) return;
        cargarHorarioActual();
        cargarOcupacionGrid(activeTabOcupacion, true);
    }, 20000);

    actualizarModalReloj();
    setInterval(actualizarModalReloj, 1000);

    // Restaurar estado minimizado del reloj si el usuario lo guardó
    if (localStorage.getItem('dashboard_reloj_minimizado') === '1') {
        toggleModalReloj(true);
    }
});

function switchMainDashboardTab(tabName) {
    if (activeMainTab === tabName) return;

    document.querySelectorAll('.main-dashboard-tab-btn').forEach(btn => {
        btn.classList.remove('bg-[#D12420]', 'text-white', 'shadow-xs');
        btn.classList.add('bg-slate-50', 'text-slate-600', 'hover:bg-slate-100');
    });

    const activeBtn = document.getElementById(`main-tab-btn-${tabName}`);
    if (activeBtn) {
        activeBtn.classList.remove('bg-slate-50', 'text-slate-600', 'hover:bg-slate-100');
        activeBtn.classList.add('bg-[#D12420]', 'text-white', 'shadow-xs');
    }

    document.querySelectorAll('.main-dashboard-tab-content').forEach(content => {
        content.classList.add('hidden');
    });

    const targetContent = document.getElementById(`main-tab-${tabName}-content`);
    if (targetContent) {
        targetContent.classList.remove('hidden');
    }

    activeMainTab = tabName;

    if (tabName === 'status-clases') {
        cargarStatusClases('hoy');
    }
}

function startCarouselAutoplay() {
    stopCarouselAutoplay();
    const container = document.getElementById('carousel-container');
    if (!container) return;

    const total = parseInt(container.getAttribute('data-total-slides') || '1');
    if (total <= 1) return;

    window.carouselAutoplayInterval = setInterval(nextSlide, 7500);
}

function stopCarouselAutoplay() {
    if (window.carouselAutoplayInterval) {
        clearInterval(window.carouselAutoplayInterval);
        window.carouselAutoplayInterval = null;
    }
}

function prevSlide() {
    const container = document.getElementById('carousel-container');
    if (!container) return;

    let current = parseInt(container.getAttribute('data-current-slide') || '0');
    const total = parseInt(container.getAttribute('data-total-slides') || '1');

    current = current > 0 ? current - 1 : total - 1;

    container.setAttribute('data-current-slide', current);
    updateCarouselState(container, current, total);
    startCarouselAutoplay();
}

function nextSlide() {
    const container = document.getElementById('carousel-container');
    if (!container) return;

    let current = parseInt(container.getAttribute('data-current-slide') || '0');
    const total = parseInt(container.getAttribute('data-total-slides') || '1');

    current = current < total - 1 ? current + 1 : 0;

    container.setAttribute('data-current-slide', current);
    updateCarouselState(container, current, total);
    startCarouselAutoplay();
}

function goToSlide(index) {
    const container = document.getElementById('carousel-container');
    if (!container) return;

    const total = parseInt(container.getAttribute('data-total-slides') || '1');

    container.setAttribute('data-current-slide', index);
    updateCarouselState(container, index, total);
    startCarouselAutoplay();
}

function updateCarouselState(container, current, total) {
    const slides = document.getElementById('carousel-slides');
    if (slides) {
        slides.style.transform = `translateX(-${current * 100}%)`;
    }

    const pageEl = document.getElementById('carousel-page-label');
    if (pageEl) {
        pageEl.textContent = String(current + 1);
    }

    for (let i = 0; i < total; i++) {
        const ind = document.getElementById(`indicator-${i}`);
        if (ind) {
            if (i === current) {
                ind.className = 'h-2 rounded-full transition-all duration-200 bg-[#D12420] w-6';
            } else {
                ind.className = 'h-2 rounded-full transition-all duration-200 bg-slate-200 w-2 hover:bg-slate-300';
            }
        }
    }
}

function obtenerDiaActual() {
    const dias = ['domingo', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];
    return dias[new Date().getDay()];
}

function obtenerModuloActual(hora = null) {
    const diaActual = obtenerDiaActual();
    if (diaActual === 'domingo') {
        return null;
    }
    const horaAhora = hora || new Date().toTimeString().slice(0, 8);

    if (!window.horariosModulos || !window.horariosModulos[diaActual]) {
        return null;
    }

    for (const [num, horario] of Object.entries(window.horariosModulos[diaActual])) {
        if (horaAhora >= horario.inicio && horaAhora <= horario.fin) {
            return parseInt(num);
        }
    }
    return null;
}

function toggleModalReloj(minimizar) {
    const expandido = document.getElementById('reloj-expandido');
    const minimizado = document.getElementById('reloj-minimizado');
    if (!expandido || !minimizado) return;

    if (minimizar) {
        expandido.classList.add('hidden');
        minimizado.classList.remove('hidden');
        localStorage.setItem('dashboard_reloj_minimizado', '1');
    } else {
        expandido.classList.remove('hidden');
        minimizado.classList.add('hidden');
        localStorage.setItem('dashboard_reloj_minimizado', '0');
    }
}

function actualizarModalReloj() {
    const ahora = new Date();
    const hora = ahora.toLocaleTimeString('es-CL', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });

    const clockEl = document.getElementById('modal-hora-actual');
    if (clockEl) {
        clockEl.textContent = hora;
    }

    const clockMinEl = document.getElementById('modal-hora-minimizada');
    if (clockMinEl) {
        clockMinEl.textContent = hora;
    }

    let modulo = '-';
    const moduloNum = obtenerModuloActual();
    if (moduloNum) {
        modulo = moduloNum;
    }

    const moduloEl = document.getElementById('modal-modulo-actual');
    if (moduloEl) {
        moduloEl.textContent = 'Módulo actual: ' + modulo;
    }
}

function cargarHorarioActual() {
    const container = document.getElementById('horarios-actual-container');
    const syncIcon = document.getElementById('btn-sync-icon');

    if (syncIcon) {
        syncIcon.classList.add('animate-spin');
    }

    const route = window.DashboardConfig ? window.DashboardConfig.horariosActualRoute : '/dashboard/horarios-actual';

    fetch(route)
        .then(response => {
            if (!response.ok) {
                throw new Error('Error al cargar la información');
            }
            return response.text();
        })
        .then(html => {
            const existingContainer = document.getElementById('carousel-container');
            const currentSlide = existingContainer ? parseInt(existingContainer.getAttribute('data-current-slide') || '0') : 0;

            container.innerHTML = html;

            const newContainer = document.getElementById('carousel-container');
            if (newContainer) {
                const total = parseInt(newContainer.getAttribute('data-total-slides') || '1');
                const targetSlide = currentSlide < total ? currentSlide : 0;
                newContainer.setAttribute('data-current-slide', targetSlide);
                updateCarouselState(newContainer, targetSlide, total);
            }
            startCarouselAutoplay();
        })
        .catch(error => {
            console.error('Error:', error);
            container.innerHTML = `
                <div class="text-center py-8 text-red-500">
                    <i class="fas fa-exclamation-triangle text-2xl mb-2"></i>
                    <p class="font-medium">No se pudieron cargar los horarios del módulo actual.</p>
                    <p class="text-xs text-gray-400 mt-1">${error.message}</p>
                </div>
            `;
        })
        .finally(() => {
            if (syncIcon) {
                setTimeout(() => {
                    syncIcon.classList.remove('animate-spin');
                }, 500);
            }
        });
}

function cambiarTabOcupacion(tipo) {
    if (activeTabOcupacion === tipo) return;

    // Resetear todos los botones al estado inactivo
    document.querySelectorAll('.tab-ocupacion-btn').forEach(btn => {
        btn.classList.remove('bg-[#D12420]', 'bg-[#D2091E]', 'text-white', 'shadow-sm');
        btn.classList.add('text-gray-600', 'hover:bg-white', 'hover:text-[#D12420]', 'hover:shadow-sm');
    });

    // Activar el botón seleccionado
    const selectedBtn = document.getElementById(`tab-ocupacion-${tipo}`);
    if (selectedBtn) {
        selectedBtn.classList.remove('text-gray-600', 'hover:bg-white', 'hover:text-[#D12420]', 'hover:text-[#D2091E]', 'hover:shadow-sm');
        selectedBtn.classList.add('bg-[#D12420]', 'text-white', 'shadow-sm');
    }

    // Actualizar parámetros de tipo en los botones de exportación
    const excelBtn = document.getElementById('btn-export-ocupacion-excel');
    if (excelBtn) {
        try {
            const url = new URL(excelBtn.href, window.location.origin);
            url.searchParams.set('tipo', tipo);
            excelBtn.href = url.toString();
        } catch (e) {}
    }
    const pdfBtn = document.getElementById('btn-export-ocupacion-pdf');
    if (pdfBtn) {
        try {
            const url = new URL(pdfBtn.href, window.location.origin);
            url.searchParams.set('tipo', tipo);
            pdfBtn.href = url.toString();
        } catch (e) {}
    }

    activeTabOcupacion = tipo;
    cargarOcupacionGrid(tipo, false);
}

function cargarOcupacionGrid(tipo, silencioso = false) {
    const container = document.getElementById('ocupacion-grid-container');
    if (!container) return;

    if (!silencioso) {
        container.innerHTML = `
            <div class="flex flex-col items-center justify-center py-20 text-gray-400">
                <div class="inline-block w-8 h-8 border-4 border-[#D12420] border-t-transparent rounded-full animate-spin mb-4"></div>
                <p class="text-sm">Cargando datos...</p>
            </div>
        `;
    }

    const baseRoute = window.DashboardConfig ? window.DashboardConfig.ocupacionDatosRoute : '/dashboard/ocupacion-datos';
    const url = `${baseRoute}?tipo=${tipo}`;

    fetch(url)
        .then(response => {
            return response.text().then(text => {
                if (!response.ok) {
                    if (text && text.includes('Error al calcular')) {
                        container.innerHTML = text;
                        return;
                    }
                    throw new Error(text || 'Error al cargar ocupación');
                }
                container.innerHTML = text;
            });
        })
        .catch(error => {
            console.error('Error:', error);
            if (!silencioso) {
                container.innerHTML = `
                    <div class="text-center py-12 text-red-500">
                        <i class="fas fa-exclamation-triangle text-2xl mb-2"></i>
                        <p class="font-medium">No se pudieron cargar los datos de ocupación.</p>
                        <p class="text-xs text-gray-400 mt-1">${error.message}</p>
                    </div>
                `;
            }
        });
}

let statusClasesAbortController = null;

function cargarStatusClases(rango = 'semana', fechaInicio = '', fechaFin = '') {
    const container = document.getElementById('status-clases-container');
    if (!container) return;

    if (statusClasesAbortController) {
        statusClasesAbortController.abort();
    }
    statusClasesAbortController = new AbortController();

    // Actualización visual inmediata de los botones para respuesta instantánea (0ms)
    const btnHoy = document.getElementById('btn-status-hoy');
    const btnSemana = document.getElementById('btn-status-semana');
    const btnMes = document.getElementById('btn-status-mes');
    const activeClasses = 'shrink-0 rounded-lg border px-2.5 py-1.5 text-[10px] font-extrabold transition sm:text-xs bg-[#D12420] text-white shadow-xs border-[#D12420]';
    const inactiveClasses = 'shrink-0 rounded-lg border px-2.5 py-1.5 text-[10px] font-extrabold transition sm:text-xs border-[#C0C0C0] bg-white text-slate-700 hover:bg-slate-100';

    if (btnHoy) btnHoy.className = (rango === 'hoy') ? activeClasses : inactiveClasses;
    if (btnSemana) btnSemana.className = (rango === 'semana') ? activeClasses : inactiveClasses;
    if (btnMes) btnMes.className = (rango === 'mes') ? activeClasses : inactiveClasses;

    container.style.opacity = '0.6';
    container.style.pointerEvents = 'none';

    let route = window.DashboardConfig ? window.DashboardConfig.statusClasesRoute : '/dashboard/status-clases';
    let url = `${route}?rango=${rango}`;
    if (fechaInicio && fechaFin) {
        url += `&fecha_inicio=${fechaInicio}&fecha_fin=${fechaFin}`;
    }

    fetch(url, { signal: statusClasesAbortController.signal })
        .then(response => response.text())
        .then(html => {
            container.innerHTML = html;
            setTimeout(initStatusClasesChart, 50);
            setTimeout(initEscuelasChart, 60);
        })
        .catch(err => {
            if (err.name === 'AbortError') return;
            console.error('Error cargando status clases:', err);
            container.innerHTML = `<div class="text-center py-8 text-rose-500">Error al cargar el status de clases.</div>`;
        })
        .finally(() => {
            container.style.opacity = '1';
            container.style.pointerEvents = 'auto';
        });
}

function irAControlDocente(estado) {
    const inicio = document.getElementById('status-fecha-inicio')?.value || '';
    const fin = document.getElementById('status-fecha-fin')?.value || '';
    const baseUrl = window.DashboardConfig?.controlDocenteRoute || '/clases-no-realizadas';
    const params = new URLSearchParams();
    if (estado) params.set('estado', estado);
    if (inicio) params.set('fecha_inicio', inicio);
    if (fin) params.set('fecha_fin', fin);
    const query = params.toString();
    window.location.href = query ? `${baseUrl}?${query}` : baseUrl;
}

function filtrarStatusClases(rango) {
    cargarStatusClases(rango);
}

function filtrarStatusClasesPersonalizado() {
    const inicio = document.getElementById('status-fecha-inicio')?.value;
    const fin = document.getElementById('status-fecha-fin')?.value;
    if (inicio && fin) {
        cargarStatusClases('personalizado', inicio, fin);
    }
}

function initStatusClasesChart() {
    const canvas = document.getElementById('chart-status-clases-canvas');
    if (!canvas || !window.Chart) return;

    const realizadas = parseInt(canvas.dataset.realizadas || '0');
    const recuperadas = parseInt(canvas.dataset.recuperadas || '0');
    const justificadas = parseInt(canvas.dataset.justificadas || '0');
    const totalImpartidasDataset = parseInt(canvas.dataset.totalImpartidas || '0');
    const noRegistradas = parseInt(canvas.dataset.noRegistradas || '0');
    const pctImpartidas = parseFloat(canvas.dataset.pctImpartidas || '0');
    const pctNoRegistradas = parseFloat(canvas.dataset.pctNoRegistradas || '0');
    const totalClases = parseInt(canvas.dataset.totalClases || '0');

    const impartidasTotal = totalImpartidasDataset > 0 ? totalImpartidasDataset : (realizadas + recuperadas + justificadas);

    const centerValor = document.getElementById('center-label-valor');
    const centerSub = document.getElementById('center-label-sub');

    if (statusClasesChartInstance) {
        statusClasesChartInstance.destroy();
    }

    const ctx = canvas.getContext('2d');

    const chartData = totalClases === 0 ? [1] : [impartidasTotal, noRegistradas];
    const chartColors = totalClases === 0 ? ['#e2e8f0'] : ['#10B981', '#D12420'];
    const chartHoverColors = totalClases === 0 ? ['#cbd5e1'] : ['#059669', '#950101'];

    statusClasesChartInstance = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: totalClases === 0 ? ['Sin Clases en Período'] : ['Clases Impartidas / Efectivas', 'No Registradas / No Realizadas'],
            datasets: [{
                data: chartData,
                backgroundColor: chartColors,
                hoverBackgroundColor: chartHoverColors,
                borderWidth: 2,
                borderColor: '#ffffff',
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '74%',
            onClick: (event, activeElements) => {
                if (activeElements && activeElements.length > 0 && totalClases > 0) {
                    const idx = activeElements[0].index;
                    if (idx === 0) {
                        irAControlDocente('impartidas');
                    } else if (idx === 1) {
                        irAControlDocente('no_realizada');
                    }
                }
            },
            onHover: (event, activeElements) => {
                if (canvas) {
                    canvas.style.cursor = (activeElements && activeElements.length > 0 && totalClases > 0) ? 'pointer' : 'default';
                }
                if (!centerValor || !centerSub) return;
                const centerDetail = document.getElementById('center-label-detail');

                if (activeElements && activeElements.length > 0 && totalClases > 0) {
                    const idx = activeElements[0].index;
                    if (idx === 0) {
                        centerValor.textContent = `${impartidasTotal}`;
                        centerValor.className = 'text-3xl font-black text-[#10B981] tracking-tight leading-none';
                        centerSub.textContent = `Impartidas (${pctImpartidas}%)`;
                        centerSub.className = 'text-[11px] font-extrabold text-emerald-700 uppercase tracking-wide mt-1';
                        if (centerDetail) {
                            centerDetail.textContent = `Norm. ${realizadas} + Recup. ${recuperadas}`;
                            centerDetail.classList.remove('hidden');
                        }
                    } else {
                        centerValor.textContent = `${noRegistradas}`;
                        centerValor.className = 'text-3xl font-black text-[#D12420] tracking-tight leading-none';
                        centerSub.textContent = `Sin Registro (${pctNoRegistradas}%)`;
                        centerSub.className = 'text-[11px] font-extrabold text-[#950101] uppercase tracking-wide mt-1';
                        if (centerDetail) {
                            centerDetail.textContent = `de ${totalClases} clases totales`;
                            centerDetail.classList.remove('hidden');
                        }
                    }
                } else {
                    centerValor.textContent = `${pctImpartidas}%`;
                    centerValor.className = 'text-3xl font-black text-slate-800 tracking-tight leading-none';
                    centerSub.textContent = 'Cumplimiento';
                    centerSub.className = 'text-[11px] font-extrabold text-[#10B981] uppercase tracking-wide mt-1';
                    if (centerDetail) {
                        centerDetail.classList.add('hidden');
                        centerDetail.textContent = '';
                    }
                }
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    enabled: false,
                },
            }
        }
    });
}

window.prevSlide = prevSlide;
window.nextSlide = nextSlide;
window.goToSlide = goToSlide;
window.cambiarTabOcupacion = cambiarTabOcupacion;
window.switchMainDashboardTab = switchMainDashboardTab;
window.filtrarStatusClases = filtrarStatusClases;
window.filtrarStatusClasesPersonalizado = filtrarStatusClasesPersonalizado;
window.cargarHorarioActual = cargarHorarioActual;
window.cargarOcupacionGrid = cargarOcupacionGrid;
window.cargarStatusClases = cargarStatusClases;

function irAControlDocentePorEscuela(escuela, estado = '') {
    const inicio = document.getElementById('status-fecha-inicio')?.value || '';
    const fin = document.getElementById('status-fecha-fin')?.value || '';
    const baseUrl = window.DashboardConfig?.controlDocenteRoute || '/clases-no-realizadas';
    const params = new URLSearchParams();
    if (escuela) params.set('escuela', escuela);
    if (estado) params.set('estado', estado);
    if (inicio) params.set('fecha_inicio', inicio);
    if (fin) params.set('fecha_fin', fin);
    const query = params.toString();
    window.location.href = query ? `${baseUrl}?${query}` : baseUrl;
}
window.irAControlDocentePorEscuela = irAControlDocentePorEscuela;

function irAControlDocenteConBusqueda(search, estado = '') {
    const inicio = document.getElementById('status-fecha-inicio')?.value || '';
    const fin = document.getElementById('status-fecha-fin')?.value || '';
    const baseUrl = window.DashboardConfig?.controlDocenteRoute || '/clases-no-realizadas';
    const params = new URLSearchParams();
    if (search) params.set('search', search);
    if (estado) params.set('estado', estado);
    if (inicio) params.set('fecha_inicio', inicio);
    if (fin) params.set('fecha_fin', fin);
    const query = params.toString();
    window.location.href = query ? `${baseUrl}?${query}` : baseUrl;
}
window.irAControlDocenteConBusqueda = irAControlDocenteConBusqueda;

function initEscuelasChart() {
    const canvas = document.getElementById('chart-escuelas-canvas');
    if (!canvas || !window.Chart) return;

    let escuelas = [];
    try {
        escuelas = JSON.parse(canvas.dataset.escuelas || '[]');
    } catch (e) {
        escuelas = [];
    }

    if (!Array.isArray(escuelas) || escuelas.length === 0) {
        if (escuelasChartInstance) {
            escuelasChartInstance.destroy();
            escuelasChartInstance = null;
        }
        return;
    }

    if (escuelasChartInstance) {
        escuelasChartInstance.destroy();
    }

    const fullNames = escuelas.map(e => e.nombre || 'Sin Escuela');
    const labels = escuelas.map(e => {
        let n = e.nombre || 'Sin Escuela';
        const nombreCorto = n.replace(/^Escuela de\s+/i, '');
        if (nombreCorto.length > 18) {
            const words = nombreCorto.split(' ');
            const mid = Math.ceil(words.length / 2);
            return [words.slice(0, mid).join(' '), words.slice(mid).join(' ')];
        }
        return nombreCorto;
    });
    const dataImpartidas = escuelas.map(e => e.impartidas || 0);
    const dataNoRegistradas = escuelas.map(e => e.no_registradas || 0);
    const dataPcts = escuelas.map(e => e.pct || 0);

    const ctx = canvas.getContext('2d');

    escuelasChartInstance = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Impartidas / Efectivas',
                    data: dataImpartidas,
                    backgroundColor: '#10B981',
                    hoverBackgroundColor: '#059669',
                    borderRadius: 5,
                    maxBarThickness: 24,
                    categoryPercentage: 0.65,
                    barPercentage: 0.85,
                    borderSkipped: false,
                },
                {
                    label: 'No Registradas',
                    data: dataNoRegistradas,
                    backgroundColor: '#D12420',
                    hoverBackgroundColor: '#950101',
                    borderRadius: 5,
                    maxBarThickness: 24,
                    categoryPercentage: 0.65,
                    barPercentage: 0.85,
                    borderSkipped: false,
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            onClick: (event, activeElements) => {
                if (activeElements && activeElements.length > 0) {
                    const idx = activeElements[0].index;
                    const escName = fullNames[idx];
                    const datasetIdx = activeElements[0].datasetIndex;
                    const estado = datasetIdx === 1 ? 'no_realizada' : 'impartidas';
                    irAControlDocentePorEscuela(escName, estado);
                }
            },
            onHover: (event, activeElements) => {
                if (canvas) {
                    canvas.style.cursor = (activeElements && activeElements.length > 0) ? 'pointer' : 'default';
                }
            },
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        boxWidth: 12,
                        boxHeight: 12,
                        useBorderRadius: true,
                        borderRadius: 3,
                        font: {
                            weight: 'bold',
                            size: 11
                        }
                    }
                },
                tooltip: {
                    backgroundColor: '#1e293b',
                    titleFont: { weight: 'bold', size: 12 },
                    bodyFont: { size: 11 },
                    padding: 10,
                    cornerRadius: 8,
                    callbacks: {
                        title: function(context) {
                            const idx = context[0].dataIndex;
                            return fullNames[idx];
                        },
                        afterBody: function(context) {
                            const idx = context[0].dataIndex;
                            return `Cumplimiento: ${dataPcts[idx]}%`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: {
                        font: { size: 10, weight: '600' },
                        color: '#475569',
                    }
                },
                y: {
                    beginAtZero: true,
                    suggestedMax: 10,
                    grid: { color: '#f1f5f9' },
                    ticks: {
                        precision: 0,
                        font: { size: 10 },
                        color: '#64748b',
                    }
                }
            }
        }
    });
}

window.toggleModalReloj = toggleModalReloj;
window.irAControlDocente = irAControlDocente;
window.irAControlDocentePorEscuela = irAControlDocentePorEscuela;
window.irAControlDocenteConBusqueda = irAControlDocenteConBusqueda;
window.initEscuelasChart = initEscuelasChart;

function navegarAControlDocente(extraParams = {}) {
    const baseUrl = document.getElementById('dashboard-config')?.dataset.controlDocenteRoute || '/clases-no-realizadas';
    const inicio = document.getElementById('status-fecha-inicio')?.value || '';
    const fin = document.getElementById('status-fecha-fin')?.value || '';
    const params = new URLSearchParams();

    Object.entries(extraParams).forEach(([key, val]) => {
        if (val) params.set(key, val);
    });
    if (inicio) params.set('fecha_inicio', inicio);
    if (fin) params.set('fecha_fin', fin);

    const query = params.toString();
    window.location.href = query ? `${baseUrl}?${query}` : baseUrl;
}

window.irAControlDocente = (estado) => navegarAControlDocente({ estado });
window.irAControlDocentePorEscuela = (escuela, estado = '') => navegarAControlDocente({ escuela, estado });
window.irAControlDocenteConBusqueda = (search, estado = '') => navegarAControlDocente({ search, estado });
