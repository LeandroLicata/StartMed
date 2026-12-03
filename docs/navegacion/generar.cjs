// Generador de los esquemas de navegación de StartMed: uno general y uno por rol,
// en PNG 16:9 (3840x2160). Es el "archivo editable" de las imágenes de esta carpeta.
// Es .cjs porque el package.json del proyecto declara "type": "module": con
// extensión .js, Node lo cargaría como módulo ES y fallaría en el primer require().
//
// Cómo regenerarlas (desde la raíz del proyecto, con internet para las fuentes):
//   npx playwright install chromium      (solo la primera vez, si no corriste la E2E)
//   node docs/navegacion/generar.cjs     (todas)
//   node docs/navegacion/generar.cjs 2   (solo las que empiezan con "2", el cirujano)
//
// Qué tocar si cambia la navegación: los datos están arriba de todo (STAFF_INGRESO,
// TABS_EXP, ROLES); el paciente y el esquema general, en paginaPaciente() y
// paginaGeneral(). Fuente de verdad: app/Support/Navegacion.php, routes/web.php y
// los permisos de CLAUDE.md («Authorization»).
const fs = require('fs');
const os = require('os');
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch { ({ chromium } = require('@playwright/test')); }

const OUT = __dirname;
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'navegacion-'));
const LOGO = path.join(__dirname, '../../public/img/logo-hu-blanco.svg');
// Montserrat y Material Symbols: de Google Fonts, salvo que FUENTES_DIR apunte a
// una carpeta con los paquetes npm `@fontsource/montserrat` y `material-symbols`.
const F = process.env.FUENTES_DIR;
const FUENTES = F
  ? `@font-face{font-family:'Material Symbols Rounded';font-weight:100 700;src:url(file://${F}/material-symbols/material-symbols-rounded.woff2) format('woff2');font-display:block}
${[400, 500, 600, 700, 800].map((w) => `@font-face{font-family:'Montserrat';font-weight:${w};src:url(file://${F}/@fontsource/montserrat/files/montserrat-latin-${w}-normal.woff2) format('woff2')}`).join('\n')}`
  : `@import url('https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,1,0&display=block');`;

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const ic = (n, cls = '') => `<span class="ms ${cls}">${n}</span>`;

// ---------------------------------------------------------------------------
// Datos
// ---------------------------------------------------------------------------
const STAFF_INGRESO = [
  ['home', 'Inicio', '/'],
  ['badge', 'Ingresar como personal', 'botón del inicio'],
  ['login', 'Usuario y contraseña', '/login'],
  ['key', 'Código de verificación', 'solo si la activó'],
];

const TABS_EXP = [
  ['check_circle', 'Resumen'], ['no_food', 'Preparación'], ['science', 'Estudios prequirúrgicos'],
  ['inventory_2', 'Materiales y presupuesto'], ['bloodtype', 'Hemoderivados'], ['vaccines', 'Profilaxis ATB / SAMR'],
  ['shield', 'Autorización financiador'], ['stethoscope', 'Evaluación anestésica'],
];

const ROLES = [
  {
    id: '1-gestor', nombre: 'Gestor de quirófano', icono: 'manage_accounts',
    resumen: 'Coordina todas las cirugías: las programa, sigue el checklist y reprograma.',
    inicio: 'Tablero',
    menu: [
      { e: 'Tablero', i: 'home', r: '/dashboard', d: 'Agenda de hoy por quirófano, pacientes listos y casos en riesgo', f: [], exp: true },
      { e: 'Cirugías', i: 'event', r: '/cirugias', d: 'Todas las cirugías, con filtros por estado, quirófano y fecha', f: ['Listado', 'Nueva cirugía', 'Buscar o crear paciente', 'Comprobar y guardar'], exp: true },
      { e: 'Agenda', i: 'schedule', r: '/agenda', d: 'Calendario de quirófanos', f: ['Mes / Semana', 'Día'], exp: true },
      { e: 'Pacientes', i: 'groups', r: '/pacientes', d: 'Buscar, dar de alta y editar pacientes y sus obras sociales', f: ['Buscar', 'Ficha', 'Editar / Nuevo'], exp: true },
    ],
    exp: {
      permiso: ['editar', 'Modifica cualquier cirugía'],
      acciones: ['Reprogramar', 'Cancelar', 'Reasignar cirujano o anestesista', 'Ver como el paciente'],
    },
  },
  {
    id: '2-cirujano', nombre: 'Cirujano', icono: 'personal_injury',
    resumen: 'Sigue sus pacientes y resuelve lo que le toca de cada cirugía.',
    inicio: 'Mis cirugías',
    menu: [
      { e: 'Mis cirugías', i: 'personal_injury', r: '/cirujano', d: 'Sus métricas, las cirugías de hoy y las próximas', f: [], exp: true },
      { e: 'Pacientes', i: 'groups', r: '/pacientes', d: 'Buscar pacientes y ver su ficha (solo lectura)', f: ['Buscar', 'Ficha'], exp: true },
      { e: 'Agenda', i: 'schedule', r: '/cirujano/agenda', d: 'Sus cirugías en el calendario', f: ['Mes / Semana', 'Día'], exp: true },
      { e: 'Historial de cirugías', i: 'history', r: '/cirujano/historial', d: 'Todas sus cirugías registradas, paginadas', f: [], exp: true },
    ],
    exp: {
      permiso: ['parcial', 'Modifica solo las cirugías donde es el titular; las demás, solo lectura'],
      acciones: ['Preparación, estudios y materiales', 'Hisopado, profilaxis y autorización'],
    },
  },
  {
    id: '3-anestesista', nombre: 'Anestesista', icono: 'stethoscope',
    resumen: 'Evalúa a cada paciente antes de la cirugía y mantiene el cuestionario.',
    inicio: 'Evaluaciones',
    menu: [
      { e: 'Evaluaciones', i: 'stethoscope', r: '/anestesista', d: 'Bandeja de pendientes: riesgo ASA, alergias y lo que respondió el paciente', f: ['Bandeja', 'Cargar evaluación'], exp: true },
      { e: 'Pacientes', i: 'groups', r: '/pacientes', d: 'Buscar pacientes y ver su ficha (solo lectura)', f: ['Buscar', 'Ficha'], exp: true },
      { e: 'Agenda', i: 'schedule', r: '/cirujano/agenda', d: 'Las cirugías donde es el anestesista', f: ['Mes / Semana', 'Día'], exp: true },
      { e: 'Historial de cirugías', i: 'history', r: '/cirujano/historial', d: 'Todas sus cirugías registradas, paginadas', f: [], exp: true },
      { e: 'Cuestionario preanestésico', i: 'assignment', r: '/admin/cuestionario', d: 'Las preguntas que responde el paciente en el portal', f: ['Versiones', 'Preguntas', 'Respuestas'], exp: false },
    ],
    exp: {
      permiso: ['parcial', 'Carga y edita la evaluación; en sus cirugías, también estudios, materiales y hemoderivados'],
      acciones: ['Cargar o editar la evaluación anestésica', 'Pedir estudios y hemoderivados'],
    },
  },
  {
    id: '4-direccion', nombre: 'Dirección médica', icono: 'monitoring',
    resumen: 'Mira cómo viene el quirófano: volumen, suspensiones y uso.',
    inicio: 'Tablero',
    menu: [
      { e: 'Tablero', i: 'home', r: '/dashboard', d: 'El mismo tablero del gestor: agenda de hoy y casos en riesgo', f: [], exp: true },
      { e: 'Dirección', i: 'monitoring', r: '/direccion', d: 'Volumen de los últimos 6 meses, tasa de suspensión contra el objetivo y uso de cada quirófano', f: [], exp: false },
    ],
    exp: { permiso: ['lectura', 'Solo lectura: ve todo el expediente, sin botones de edición'], acciones: [] },
  },
  {
    id: '5-administrador', nombre: 'Administrador', icono: 'admin_panel_settings',
    resumen: 'Mantiene lo que alimenta al sistema: personas, usuarios, catálogos y plantillas.',
    inicio: 'Catálogos',
    menu: [
      { e: 'Usuarios', i: 'manage_accounts', r: '/admin/usuarios', d: 'Roles, clave, verificación en dos pasos, baja y reactivación', f: ['Listado', 'Nuevo / Editar'] },
      { e: 'Personas', i: 'badge', r: '/admin/personas', d: 'Datos de cada persona, baja y reactivación', f: ['Listado', 'Nueva / Editar'] },
      { e: 'Consentimientos', i: 'draw', r: '/admin/consentimientos', d: 'Plantillas por tipo de cirugía, con versiones', f: ['Tipo de cirugía', 'Versiones', 'Nueva / Corregir'] },
      { e: 'Cuestionario preanestésico', i: 'assignment', r: '/admin/cuestionario', d: 'Lo que responde el paciente en el portal', f: ['Versiones', 'Preguntas', 'Respuestas'] },
      { e: 'Proveedores y precios', i: 'inventory_2', r: '/admin/precios', d: 'Qué proveedor vende cada material y a qué precio', f: ['Material', 'Proveedores', 'Medidas'] },
      { e: 'Auditoría', i: 'description', r: '/admin/auditoria', d: 'Quién cambió qué y cuándo, con filtros', f: [] },
      { e: 'Catálogos', i: 'folder_open', r: '/admin', d: 'Las 27 tablas maestras del sistema', f: ['Elegir tabla', 'Listado', 'Nuevo / Editar / Baja'] },
    ],
    nota: {
      titulo: 'Puede entrar a todo, pero su menú es el suyo',
      texto: 'El administrador pasa todos los controles de acceso: si escribe la dirección de otra pantalla, entra. Pero el menú le muestra solo Administración. Si además tiene otro rol (por ejemplo, gestor), ve también ese bloque.',
    },
  },
];

// ---------------------------------------------------------------------------
// Estilos comunes
// ---------------------------------------------------------------------------
const CSS = `
${FUENTES}
:root{--azul:#003764;--azulOsc:#00284A;--azulClaro:#004A85;--azulSuave:#D8E3ED;--azulTenue:#EEF3F8;
--dorado:#C7A36E;--doradoOsc:#AB8850;--doradoTenue:#F8F2E8;--gris:#59595B;--grisMedio:#8B8B8D;--grisSuave:#D7D7D8;--fondo:#F4F4F5;
--verde:#1E8E5A;--verdeTenue:#E6F4EC;--ambar:#B7791F;--ambarTenue:#FBF1DD;--linea:#9DB2C7}
*{box-sizing:border-box;margin:0;padding:0}
html,body{width:1920px;height:1080px;overflow:hidden}
body{font-family:'Montserrat',Arial,sans-serif;color:var(--gris);background:#fff;position:relative}
.ms{font-family:'Material Symbols Rounded';font-weight:400;font-style:normal;line-height:1;letter-spacing:normal;text-transform:none;display:inline-block;white-space:nowrap;direction:ltr;font-feature-settings:'liga';-webkit-font-smoothing:antialiased;font-variation-settings:'FILL' 1}
.mono{font-family:Consolas,'DejaVu Sans Mono',monospace}
header{height:136px;background:var(--azul);display:flex;align-items:center;padding:0 64px;gap:36px;color:#fff}
header img{height:52px}
header .sep{width:1px;height:64px;background:rgba(255,255,255,.25)}
header .rol{display:flex;align-items:center;gap:20px;flex:1}
header .rolIc{width:68px;height:68px;border-radius:50%;background:var(--dorado);display:flex;align-items:center;justify-content:center;color:var(--azul)}
header .rolIc .ms{font-size:40px}
header h1{font-size:38px;font-weight:800;letter-spacing:-.3px}
header h1 small{font-weight:500;color:var(--dorado);font-size:20px;display:block;letter-spacing:0;margin-bottom:2px;text-transform:uppercase;letter-spacing:1.5px}
header p{font-size:18px;color:#DCE6F0;margin-top:4px}
header .inicio{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.25);border-radius:999px;padding:12px 24px;font-size:17px;display:flex;align-items:center;gap:10px}
header .inicio b{color:var(--dorado)}
.ingreso{display:flex;align-items:center;gap:14px;padding:22px 64px 0}
.ingreso .lbl{font-size:14px;font-weight:700;color:var(--grisMedio);text-transform:uppercase;letter-spacing:1.5px;width:112px}
.paso{display:flex;align-items:center;gap:10px;background:var(--fondo);border-radius:12px;padding:10px 16px;font-size:16px;font-weight:600;color:var(--azul)}
.paso .ms{font-size:22px;color:var(--azulClaro)}
.paso small{display:block;font-weight:500;font-size:12.5px;color:var(--grisMedio)}
.paso.fin{background:var(--doradoTenue);border:1.5px solid var(--dorado)}
.flecha{color:var(--dorado);font-size:26px}
footer{position:absolute;left:64px;right:64px;bottom:26px;display:flex;align-items:center;gap:28px;font-size:15px;color:var(--gris)}
footer .t{font-weight:700;color:var(--azul)}
footer .it{display:flex;align-items:center;gap:8px}
footer .it .ms{font-size:21px;color:var(--azulClaro)}
footer .ley{margin-left:auto;display:flex;gap:22px;align-items:center;color:var(--grisMedio);font-size:14px}
footer .ley i{display:inline-block;width:34px;height:0;border-top:2.5px solid var(--linea);vertical-align:middle;margin-right:8px;position:relative}
.badgeIni{display:inline-flex;align-items:center;gap:4px;background:var(--dorado);color:var(--azulOsc);font-size:11.5px;font-weight:700;border-radius:999px;padding:3px 10px;text-transform:uppercase;letter-spacing:.6px}
svg.cx{position:absolute;left:0;top:0;width:1920px;height:1080px;pointer-events:none;z-index:0}
.n{position:relative;z-index:1}
/* Menú lateral */
.side{background:var(--azul);border-radius:18px;padding:22px 14px;color:#fff;display:flex;flex-direction:column;gap:6px;box-shadow:0 10px 30px rgba(0,40,74,.18)}
.side .cab{font-size:12.5px;letter-spacing:1.5px;text-transform:uppercase;color:var(--dorado);font-weight:700;padding:2px 14px 12px}
.side .item{display:flex;align-items:center;gap:14px;padding:13px 14px;border-radius:12px;font-size:17px;font-weight:600}
.side .item .ms{font-size:25px;color:#C9D7E6}
.side .item.on{background:rgba(255,255,255,.12)}
.side .item.on .ms{color:var(--dorado)}
/* Tarjetas */
.card{background:#fff;border:1.5px solid var(--grisSuave);border-radius:16px;padding:16px 20px;box-shadow:0 4px 14px rgba(0,0,0,.05)}
.card .tt{display:flex;align-items:center;gap:10px;font-size:19px;font-weight:700;color:var(--azul)}
.card .tt .ruta{margin-left:auto;font-size:13.5px;color:var(--grisMedio);font-weight:400}
.card .dd{font-size:14.5px;margin-top:5px;line-height:1.35}
.card.compacta{padding:11px 18px}.card.compacta .tt{font-size:17.5px}.card.compacta .dd{font-size:13.5px;margin-top:3px}.card.compacta .chips{margin-top:7px}.card.compacta .chip{font-size:12.5px;padding:4px 9px}
.chips{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin-top:10px}
.chip{background:var(--azulTenue);color:var(--azul);font-size:13.5px;font-weight:600;border-radius:8px;padding:5px 11px}
.chips .ms{font-size:18px;color:var(--dorado)}
/* Expediente */
.exp{background:var(--azulTenue);border:2px solid var(--azul);border-radius:18px;padding:20px 22px}
.exp .tt{display:flex;align-items:center;gap:12px;font-size:22px;font-weight:800;color:var(--azul)}
.exp .tt .ms{font-size:30px;color:var(--azul)}
.exp .ruta{font-size:14px;color:var(--grisMedio);margin:4px 0 14px 42px}
.exp h4{font-size:12.5px;letter-spacing:1.3px;text-transform:uppercase;color:var(--grisMedio);margin:14px 0 8px}
.tabs{display:grid;grid-template-columns:1fr 1fr;gap:6px}
.tab{background:#fff;border-radius:9px;padding:7px 10px;font-size:13.5px;font-weight:600;color:var(--azul);display:flex;align-items:center;gap:7px}
.tab .ms{font-size:18px;color:var(--azulClaro)}
.acc{display:flex;flex-direction:column;gap:5px}
.acc div{font-size:14.5px;display:flex;gap:8px;align-items:center}
.acc .ms{font-size:18px;color:var(--dorado)}
.perm{margin-top:16px;border-radius:12px;padding:12px 14px;font-size:14.5px;font-weight:600;display:flex;gap:10px;align-items:center;line-height:1.3}
.perm .ms{font-size:26px}
.perm.editar{background:var(--verdeTenue);color:#14603D}.perm.editar .ms{color:var(--verde)}
.perm.parcial{background:var(--ambarTenue);color:#7A4F0F}.perm.parcial .ms{color:var(--ambar)}
.perm.lectura{background:#fff;color:var(--gris);border:1.5px dashed var(--grisMedio)}.perm.lectura .ms{color:var(--grisMedio)}
`;

// Dibuja conectores ortogonales entre nodos. Cada arista: [desde, hasta, opciones]
// lado: 'h' (derecha → izquierda) | 'v' (abajo → arriba). xm: columna del codo.
const CONECTORES = `
<script>
function dibujar(aristas){
  const svg=document.querySelector('svg.cx');
  const ns='http://www.w3.org/2000/svg';
  const defs=document.createElementNS(ns,'defs');
  defs.innerHTML='<marker id="pt" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="#9DB2C7"/></marker>'+
                 '<marker id="ptd" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="#C7A36E"/></marker>';
  svg.appendChild(defs);
  const R=(id)=>document.getElementById(id).getBoundingClientRect();
  for(const [a,b,o={}] of aristas){
    const A=R(a),B=R(b);let d;const r=10;
    if((o.lado||'h')==='h'){
      const x1=A.right+(o.dx1??0),y1=o.y1??(A.top+A.height/2),x2=B.left-2,y2=o.y2??(B.top+B.height/2);
      const xm=o.xm??(x1+x2)/2;
      if(Math.abs(y1-y2)<1){d='M'+x1+','+y1+' H'+x2;}
      else{const s=y2>y1?1:-1;d='M'+x1+','+y1+' H'+(xm-r)+' Q'+xm+','+y1+' '+xm+','+(y1+s*r)+' V'+(y2-s*r)+' Q'+xm+','+y2+' '+(xm+r)+','+y2+' H'+x2;}
    }else{
      const x1=o.x1??(A.left+A.width/2),y1=A.bottom,x2=o.x2??(B.left+B.width/2),y2=B.top-2;
      const ym=o.ym??(y1+y2)/2;
      if(Math.abs(x1-x2)<1){d='M'+x1+','+y1+' V'+y2;}
      else{const s=x2>x1?1:-1;d='M'+x1+','+y1+' V'+(ym-r)+' Q'+x1+','+ym+' '+(x1+s*r)+','+ym+' H'+(x2-s*r)+' Q'+x2+','+ym+' '+x2+','+(ym+r)+' V'+y2;}
    }
    const p=document.createElementNS(ns,'path');
    p.setAttribute('d',d);p.setAttribute('fill','none');
    p.setAttribute('stroke',o.dorado?'#C7A36E':'#9DB2C7');p.setAttribute('stroke-width',o.grueso?3.5:2.5);
    if(o.punteado)p.setAttribute('stroke-dasharray','7 6');
    if(!o.sinPunta)p.setAttribute('marker-end',o.dorado?'url(#ptd)':'url(#pt)');
    svg.appendChild(p);
  }
}
</script>`;

function pagina(cuerpo, aristas) {
  return `<!doctype html><html lang="es"><head><meta charset="utf-8"><style>${CSS}</style>${CONECTORES}</head>
<body><svg class="cx"></svg>${cuerpo}
<script>document.fonts.ready.then(()=>{dibujar(${JSON.stringify(aristas)});document.body.dataset.listo='1';});</script></body></html>`;
}

function cabecera(r, inicio) {
  return `<header><img src="file://${LOGO}"><div class="sep"></div>
  <div class="rol"><div class="rolIc">${ic(r.icono)}</div><div><h1><small>Navegación por rol</small>${esc(r.nombre)}</h1><p>${esc(r.resumen)}</p></div></div>
  ${inicio ? `<div class="inicio">${ic('flag')} Pantalla inicial: <b>${esc(inicio)}</b></div>` : ''}</header>`;
}

function franjaIngreso(pasos, fin) {
  const items = pasos.map(([i, t, s]) => `<div class="paso">${ic(i)}<div>${esc(t)}${s ? `<small>${esc(s)}</small>` : ''}</div></div>`);
  if (fin) items.push(`<div class="paso fin">${ic('flag')}<div>${esc(fin[0])}<small>${esc(fin[1])}</small></div></div>`);
  return `<div class="ingreso"><div class="lbl">Ingreso</div>${items.join(`<span class="ms flecha">arrow_forward</span>`)}</div>`;
}

function pie(items) {
  return `<footer><span class="t">Siempre a mano:</span>${items.map(([i, t]) => `<span class="it">${ic(i)}${esc(t)}</span>`).join('')}
  <span class="ley"><span><i></i>navega a</span><span class="badgeIni">${ic('flag')} inicial</span><span>= pantalla al entrar</span></span></footer>`;
}

// ---------------------------------------------------------------------------
// Rol del personal
// ---------------------------------------------------------------------------
function paginaStaff(r) {
  const n = r.menu.length;
  const conExp = !!r.exp;
  const top = 262, alto = 1080 - top - 92; // zona central
  const sideW = 330, gap = 120, xSide = 64;
  const xCards = xSide + sideW + gap;
  const cardsW = conExp ? 830 : (r.nota ? 760 : 900);
  const xDer = xCards + cardsW + (conExp ? 110 : 70);
  const derW = 1920 - 64 - xDer;
  const gapCards = n > 5 ? 12 : n > 3 ? 18 : 26;

  const inicialIdx = r.menu.findIndex((m) => m.e === r.inicio);
  const compacto = n > 5;
  const side = `<div style="position:absolute;left:${xSide}px;top:${top}px;width:${sideW}px;height:${alto}px;display:flex;align-items:center"><div class="n side" id="side" style="width:100%">
    <div class="cab">${r.id.includes('admin') ? 'Administración' : 'Menú lateral'}</div>
    ${r.menu.map((m, k) => `<div class="item${k === inicialIdx ? ' on' : ''}" id="m${k}">${ic(m.i)}${esc(m.e)}</div>`).join('')}
  </div></div>`;

  const cards = r.menu.map((m, k) => {
    const flujo = m.f.length
      ? `<div class="chips">${m.f.map((c) => `<span class="chip">${esc(c)}</span>`).join(ic('arrow_forward'))}${m.exp ? ic('arrow_forward') + '<span class="chip" style="background:var(--azul);color:#fff">Expediente</span>' : ''}</div>`
      : '';
    return `<div class="n card${compacto ? ' compacta' : ''}" id="c${k}">
      <div class="tt">${esc(m.e)}${k === inicialIdx ? ` <span class="badgeIni">${ic('flag')} inicial</span>` : ''}<span class="ruta mono">${esc(m.r)}</span></div>
      <div class="dd">${esc(m.d)}</div>${flujo}</div>`;
  }).join('');
  const colCards = `<div style="position:absolute;left:${xCards}px;top:${top}px;width:${cardsW}px;height:${alto}px;display:flex;flex-direction:column;justify-content:center;gap:${gapCards}px">${cards}</div>`;

  let der = '';
  const aristas = r.menu.map((m, k) => [`m${k}`, `c${k}`, { xm: xSide + sideW + gap / 2 }]);
  if (conExp) {
    der = `<div style="position:absolute;left:${xDer}px;top:${top}px;width:${derW}px;height:${alto}px;display:flex;align-items:center">
      <div class="n exp" id="exp" style="width:100%">
        <div class="tt">${ic('assignment')}Expediente de la cirugía</div>
        <div class="ruta mono">/cirugias/{id}</div>
        <h4>8 pestañas</h4>
        <div class="tabs">${TABS_EXP.map(([i, t]) => `<div class="tab">${ic(i)}${esc(t)}</div>`).join('')}</div>
        ${r.exp.acciones.length ? `<h4>Puede</h4><div class="acc">${r.exp.acciones.map((a) => `<div>${ic('chevron_right')}${esc(a)}</div>`).join('')}</div>` : ''}
        <div class="perm ${r.exp.permiso[0]}">${ic(r.exp.permiso[0] === 'editar' ? 'edit' : r.exp.permiso[0] === 'parcial' ? 'person_check' : 'visibility')}${esc(r.exp.permiso[1])}</div>
      </div></div>`;
    r.menu.forEach((m, k) => { if (m.exp) aristas.push([`c${k}`, 'exp', { xm: xCards + cardsW + 55, y2: null }]); });
  } else if (r.nota) {
    der = `<div style="position:absolute;left:${xDer}px;top:${top}px;width:${derW}px;height:${alto}px;display:flex;align-items:center">
      <div class="n exp" style="width:100%;background:var(--doradoTenue);border-color:var(--dorado)">
        <div class="tt" style="font-size:20px">${ic('key')}${esc(r.nota.titulo)}</div>
        <div class="dd" style="font-size:16px;line-height:1.5;margin-top:14px">${esc(r.nota.texto)}</div>
        <h4 style="margin-top:22px">Pantalla inicial</h4>
        <div class="dd" style="font-size:16px;line-height:1.5">Al ingresar cae en <b style="color:var(--azul)">Catálogos</b> (/admin), el índice de las 27 tablas maestras.</div>
      </div></div>`;
  }

  const inicio = r.menu[inicialIdx];
  const cuerpo = cabecera(r, r.inicio)
    + franjaIngreso(STAFF_INGRESO, [inicio.e, inicio.r])
    + side + colCards + der
    + pie([['smart_toy', 'Asistente (chat de ayuda)'], ['lock', 'Seguridad de la cuenta'], ['logout', 'Salir']]);
  // Las aristas hacia el expediente llegan al centro del expediente
  const fix = aristas.map(([a, b, o]) => (b === 'exp' ? [a, b, { xm: o.xm }] : [a, b, o]));
  return pagina(cuerpo, fix);
}

// ---------------------------------------------------------------------------
// Paciente
// ---------------------------------------------------------------------------
function paginaPaciente() {
  const r = { nombre: 'Paciente', icono: 'smartphone', resumen: 'Completa su parte desde el celular, sin contraseña.' };
  const SECC = [['home', 'Resumen'], ['upload_file', 'Estudios'], ['stethoscope', 'Preanestésica'], ['no_food', 'Preparación'], ['draw', 'Consentimiento'], ['event', 'Turnos'], ['call', 'Contacto']];
  const QUE = ['Ver el estado de cada trámite', 'Subir estudios', 'Responder el cuestionario', 'Leer el ayuno y la preparación', 'Firmar el consentimiento', 'Ver los turnos previos', 'Escribirle al equipo'];
  const top = 262;
  const COLW = 520, X0 = 64 + 230, GAP = (1792 - 230 - 3 * COLW) / 2;
  const XS = [0, 1, 2].map((k) => X0 + k * (COLW + GAP));
  const barra = `<div class="n" id="barra" style="position:absolute;left:64px;top:${top}px;width:1792px;height:70px;background:var(--azul);border-radius:16px;display:flex;align-items:center;padding:0 26px;gap:16px;box-shadow:0 10px 30px rgba(0,40,74,.18)">
    <span style="color:var(--dorado);font-size:12.5px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;width:180px">Barra superior</span>
    ${[['t0', 'event', 'Próximas', true], ['t1', 'history', 'Historial'], ['t2', 'person', 'Perfil']].map(([id, i, t, on], k) => `<div id="${id}" style="position:absolute;left:${XS[k] - 64}px;width:${COLW}px;display:flex;align-items:center;justify-content:center;gap:10px;color:#fff;font-size:18px;font-weight:600;padding:12px;border-radius:12px;${on ? 'background:rgba(255,255,255,.12)' : ''}">${ic(i)}${t}</div>`).join('')}
  </div>`;
  const colW = COLW, xs = XS;
  const yC = top + 70 + 46;
  const c0 = `<div class="n card" id="p0" style="position:absolute;left:${xs[0]}px;top:${yC}px;width:${colW}px">
    <div class="tt">Próximas cirugías <span class="badgeIni">${ic('flag')} inicial</span><span class="ruta mono">/portal</span></div>
    <div class="dd">Cada cirugía con su fecha, quirófano y qué le falta.</div>
    <div class="chips"><span class="chip" style="background:var(--doradoTenue)">${ic('event_available')} Confirmar asistencia (48 h antes)</span></div></div>`;
  const c1 = `<div class="n card" id="p1" style="position:absolute;left:${xs[1]}px;top:${yC}px;width:${colW}px">
    <div class="tt">Historial<span class="ruta mono">/portal/historial</span></div>
    <div class="dd">Las cirugías que ya pasaron, con todo lo que se cargó.</div></div>`;
  const c2 = `<div class="n card" id="p2" style="position:absolute;left:${xs[2]}px;top:${yC}px;width:${colW}px">
    <div class="tt">Mi perfil<span class="ruta mono">/portal/perfil</span></div>
    <div class="acc" style="margin-top:10px">
      <div>${ic('visibility')}<span><b style="color:var(--azul)">Mis datos:</b> nombre, DNI, nacimiento, grupo (solo lectura)</span></div>
      <div>${ic('edit')}<span><b style="color:var(--azul)">Contacto:</b> teléfonos y si acepta transfusiones</span></div>
      <div>${ic('mail')}<span><b style="color:var(--azul)">Email:</b> el nuevo se confirma con un link</span></div>
      <div>${ic('shield')}<span><b style="color:var(--azul)">Obras sociales:</b> elegir cuál es la predeterminada</span></div>
    </div></div>`;
  const detW = xs[1] + colW - xs[0];
  const yD = 690;
  const det = `<div class="n exp" id="det" style="position:absolute;left:${xs[0]}px;top:${yD}px;width:${detW}px">
    <div class="tt">${ic('assignment')}Detalle de la cirugía<span class="mono" style="margin-left:auto;font-size:14px;color:var(--grisMedio);font-weight:400">/portal/cirugias/{id}/{pestaña}</span></div>
    <h4>7 pestañas · solo ve sus propias cirugías</h4>
    <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:8px">
      ${SECC.map(([i, t], k) => `<div class="tab" style="flex-direction:column;align-items:flex-start;gap:4px;padding:9px 10px;min-height:92px"><span style="display:flex;align-items:center;gap:6px">${ic(i)}${t}</span><span style="font-weight:500;color:var(--gris);font-size:12.5px;line-height:1.3">${QUE[k]}</span></div>`).join('')}
    </div></div>`;
  const nota = `<div class="n card" style="position:absolute;left:${xs[2]}px;top:${yD}px;width:${colW}px;background:var(--doradoTenue);border-color:var(--dorado)">
    <div class="tt" style="font-size:17px">${ic('link')}Sin contraseña</div>
    <div class="dd" style="font-size:14.5px;line-height:1.45">Escribe su DNI y le llega un link por mail que sirve <b>una sola vez</b>. Su sesión es aparte de la del personal.</div></div>`;
  const aristas = [
    ['t0', 'p0', { lado: 'v' }], ['t1', 'p1', { lado: 'v' }], ['t2', 'p2', { lado: 'v' }],
    ['p0', 'det', { lado: 'v', x2: null }], ['p1', 'det', { lado: 'v' }],
  ];
  const pasos = [['home', 'Inicio', '/'], ['smartphone', 'Ingresar como paciente', 'botón del inicio'], ['badge', 'Escribe su DNI', '/portal/ingresar'], ['mail', 'Le llega un link por mail', 'de un solo uso'], ['check', 'Confirma el ingreso', '/portal/acceso/…']];
  const cuerpo = cabecera(r, 'Próximas cirugías') + franjaIngreso(pasos, ['Próximas cirugías', '/portal']) + barra + c0 + c1 + c2 + det + nota
    + pie([['smart_toy', 'Asistente (chat de ayuda)'], ['logout', 'Salir']]);
  return pagina(cuerpo, aristas);
}

// ---------------------------------------------------------------------------
// Esquema general
// ---------------------------------------------------------------------------
function paginaGeneral() {
  const nodo = (id, x, y, w, html, estilo = '') => `<div class="n card" id="${id}" style="position:absolute;left:${x}px;top:${y}px;width:${w}px;${estilo}">${html}</div>`;
  const t = (i, titulo, sub, ruta) => `<div class="tt">${ic(i)}${esc(titulo)}${ruta ? `<span class="ruta mono">${esc(ruta)}</span>` : ''}</div>${sub ? `<div class="dd">${esc(sub)}</div>` : ''}`;
  const azul = 'background:var(--azul);border-color:var(--azul);';
  const blanco = (html) => html.replace(/class="tt"/g, 'class="tt" style="color:#fff"').replace(/class="dd"/g, 'class="dd" style="color:#DCE6F0"');
  let h = '';
  // Inicio
  h += nodo('home', 64, 520, 270, blanco(t('home', 'Inicio', 'Elige entre los dos portales', '/')), azul);
  // Paciente (arriba)
  const yP = 300;
  h += nodo('pp', 430, yP, 270, t('smartphone', 'Portal del paciente', 'Botón «Ingresar como paciente»'));
  h += nodo('dni', 760, yP, 270, t('badge', 'DNI', 'Le llega un link por mail, de un solo uso', '/portal/ingresar'));
  h += nodo('pac', 1090, yP, 330, t('event', 'Próximas cirugías', 'Próximas · Historial · Perfil', '/portal') + `<div class="chips"><span class="badgeIni">${ic('flag')} paciente</span></div>`, 'border:2px solid var(--dorado)');
  // Personal (abajo)
  const yS = 690;
  h += nodo('ps', 430, yS, 270, t('badge', 'Portal del personal', 'Botón «Ingresar como personal»'));
  h += nodo('login', 760, yS, 270, t('login', 'Usuario y contraseña', 'Si activó la verificación en dos pasos, pide el código', '/login'));
  h += nodo('rol', 1090, yS, 200, t('alt_route', '¿Qué rol tiene?', 'Decide dónde aterriza'), 'background:var(--doradoTenue);border-color:var(--dorado)');
  const destinos = [
    ['d0', 'admin_panel_settings', 'Administrador', 'Catálogos', '/admin'],
    ['d1', 'manage_accounts', 'Gestor de quirófano', 'Tablero', '/dashboard'],
    ['d2', 'monitoring', 'Dirección médica', 'Tablero', '/dashboard'],
    ['d3', 'personal_injury', 'Cirujano', 'Mis cirugías', '/cirujano'],
    ['d4', 'stethoscope', 'Anestesista', 'Evaluaciones', '/anestesista'],
    ['d5', 'block', 'Sin rol asignado', 'Pantalla «sin acceso»', ''],
  ];
  const yD0 = 440, dH = 76, dGap = 8;
  destinos.forEach(([id, i, rol, pant, ruta], k) => {
    h += nodo(id, 1400, yD0 + k * (dH + dGap), 456,
      `<div class="tt" style="font-size:17px">${ic(i)}${esc(rol)}<span class="ruta mono">${esc(ruta)}</span></div><div class="dd">Entra a <b style="color:var(--azul)">${esc(pant)}</b></div>`,
      `height:${dH}px;padding:12px 18px;${k === 5 ? 'background:var(--fondo);border-style:dashed' : ''}`);
  });
  // Nota expediente compartido
  h += `<div class="n" style="position:absolute;left:430px;top:900px;width:860px;font-size:15px;line-height:1.45;color:var(--gris);display:flex;gap:12px;align-items:flex-start">${ic('assignment', '')}<span><b style="color:var(--azul)">Un mismo expediente para todos:</b> gestor, cirujano, anestesista y dirección abren la misma pantalla de cada cirugía (/cirugias/{id}); cambia solo lo que cada uno puede modificar. El orden de los destinos es el que usa el sistema: si alguien tiene dos roles, gana el de más arriba.</span></div>`;
  h = h.replace('class="ms ">assignment', 'class="ms" style="font-size:28px;color:var(--dorado)">assignment');

  const aristas = [
    ['home', 'pp', { xm: 382 }], ['home', 'ps', { xm: 382 }],
    ['pp', 'dni'], ['dni', 'pac'],
    ['ps', 'login'], ['login', 'rol'],
    ...destinos.map(([id]) => ['rol', id, { xm: 1345 }]),
  ];
  const cuerpo = `<header><img src="file://${LOGO}"><div class="sep"></div>
    <div class="rol"><div class="rolIc">${ic('account_tree')}</div><div><h1><small>Navegación</small>Cómo entra cada uno a StartMed</h1><p>Dos portales desde el inicio: el del paciente y el del personal, que lleva a cada rol a su pantalla.</p></div></div></header>
    <div style="position:absolute;left:64px;top:176px;font-size:15px;color:var(--grisMedio);font-weight:600;letter-spacing:1.4px;text-transform:uppercase">Paciente</div>
    <div style="position:absolute;left:430px;top:240px;width:990px;height:2px;"></div>
    <div style="position:absolute;left:430px;top:258px;font-size:14px;font-weight:700;color:var(--doradoOsc);letter-spacing:1.4px;text-transform:uppercase">Portal del paciente · sin contraseña</div>
    <div style="position:absolute;left:430px;top:648px;font-size:14px;font-weight:700;color:var(--azulClaro);letter-spacing:1.4px;text-transform:uppercase">Portal del personal · 5 roles</div>
    ${h}
    <footer><span class="t">Un esquema por rol:</span><span>Gestor · Cirujano · Anestesista · Dirección médica · Administrador · Paciente</span>
    <span class="ley"><span><i></i>navega a</span></span></footer>`;
  return pagina(cuerpo.replace('<div style="position:absolute;left:64px;top:176px;font-size:15px;color:var(--grisMedio);font-weight:600;letter-spacing:1.4px;text-transform:uppercase">Paciente</div>', ''), aristas);
}

// ---------------------------------------------------------------------------
(async () => {
  const solo = process.argv[2];
  const paginas = [['0-general', paginaGeneral()], ...ROLES.map((r) => [r.id, paginaStaff(r)]), ['6-paciente', paginaPaciente()]];
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1920, height: 1080 }, deviceScaleFactor: 2 });
  for (const [id, html] of paginas) {
    if (solo && !id.startsWith(solo)) continue;
    const f = path.join(TMP, `${id}.html`);
    fs.writeFileSync(f, html);
    const p = await ctx.newPage();
    await p.goto('file://' + f);
    await p.waitForSelector('body[data-listo="1"]');
    await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(OUT, `Navegacion_${id}.png`) });
    // chequeo de desbordes: elementos que salen del lienzo o se pisan con el pie
    const malos = await p.evaluate(() => [...document.querySelectorAll('.n')].filter((e) => { const r = e.getBoundingClientRect(); return r.right > 1920 || r.bottom > 1012 || r.left < 0; }).map((e) => (e.id || e.className) + ' ' + Math.round(e.getBoundingClientRect().bottom)));
    console.log(id, malos.length ? 'DESBORDA: ' + malos.join(', ') : 'ok');
    await p.close();
  }
  await browser.close();
  fs.rmSync(TMP, { recursive: true, force: true });
})().catch((e) => { console.error(e); process.exit(1); });
