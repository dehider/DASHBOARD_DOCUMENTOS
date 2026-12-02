import {exportZip} from './export-zip.js?v=20261201-2';
// Local-first dashboard: persistent data lives in this browser's IndexedDB.
const DB_NAME = 'docupanel_documents_v1';
const DB_VERSION = 1;
const MAX_BYTES = 25 * 1024 * 1024;
const defaultCategories = ['General','Administrativo','Académico','Financiero','Contratos','Otros'];
const units={'Académico':['ECACEN','ECAPMA','ECISA','ECBTI','ECSAH','ECJP','ECEDU'],'Administrativo':['RYC','GTHUM','GPIT','DIRECCIÓN']};
const $ = selector => document.querySelector(selector);
let db; let centralConfig;
let currentUser='';let initialized=false;
let documents = [];
let categories = [...defaultCategories];
let view = 'all';
let activeCategory = null;
let selectedFiles = [];
let toastTimer;
let zipDocs=[];let zipGroups=[];

function openDB(){
  return new Promise((resolve,reject)=>{
    const request = indexedDB.open(DB_NAME,DB_VERSION);
    request.onupgradeneeded = () => {
      const database = request.result;
      if(!database.objectStoreNames.contains('documents')) database.createObjectStore('documents',{keyPath:'id'});
      if(!database.objectStoreNames.contains('settings')) database.createObjectStore('settings',{keyPath:'key'});
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}
function requestToPromise(request){return new Promise((resolve,reject)=>{request.onsuccess=()=>resolve(request.result);request.onerror=()=>reject(request.error);});}
function store(name,mode='readonly'){return db.transaction(name,mode).objectStore(name);}
async function getAllDocuments(){const r=await fetch('central_upload.php?list=1',{cache:'no-store'});if(!r.ok)throw Error('Servidor no disponible');return (await r.json()).map(d=>({...d,size:Number(d.size),createdAt:Number(d.createdAt),deletedAt:d.deletedAt?Number(d.deletedAt):null,favorite:Boolean(Number(d.favorite))}));}
function getSettings(){return requestToPromise(store('settings').get('categories'));}
function put(name,data){return requestToPromise(store(name,'readwrite').put(data));}
function remove(name,key){return requestToPromise(store(name,'readwrite').delete(key));}
function formatSize(bytes){if(bytes<1024)return bytes+' B';if(bytes<1048576)return (bytes/1024).toFixed(1)+' KB';return (bytes/1048576).toFixed(1)+' MB';}
function dateLabel(time){return new Intl.DateTimeFormat('es-CO',{dateStyle:'medium'}).format(new Date(time));}
function fileType(doc){
  const name = doc.name.toLowerCase();
  const mime = doc.mime || '';
  if(/\.pdf$/.test(name)||mime==='application/pdf')return 'pdf';
  if(/\.(doc|docx|odt|rtf)$/.test(name))return 'word';
  if(/\.(xls|xlsx|csv|ods)$/.test(name))return 'excel';
  if(/\.(ppt|pptx|odp)$/.test(name))return 'ppt';
  if(/\.(png|jpe?g|gif|webp|svg|bmp)$/.test(name)||mime.startsWith('image/'))return 'image';
  return 'other';
}
const icons={pdf:'PDF',word:'DOC',excel:'XLS',ppt:'PPT',image:'IMG',other:'FILE'};
function toast(message){const node=$('#toast');node.textContent=message;node.classList.add('show');clearTimeout(toastTimer);toastTimer=setTimeout(()=>node.classList.remove('show'),3000);}
function el(tag,cls,text){const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=text;return node;}
function button(text,title,fn,cls='action'){const node=el('button',cls,text);node.type='button';node.title=title;node.setAttribute('aria-label',title);node.addEventListener('click',fn);return node;}
async function refresh(){documents=await getAllDocuments();render();}
function setView(next,category=null){view=next;activeCategory=category;$('#searchInput').value='';$('#typeFilter').value='all';render();}
function renderNavigation(){
  const total=documents.filter(d=>!d.deletedAt).length;
  $('#nav-total').textContent=total;
  document.querySelectorAll('.nav-item[data-view]').forEach(node=>node.classList.toggle('active',node.dataset.view===view&&activeCategory===null));
  const nav=$('#categoryNav');nav.replaceChildren();
  for(const category of categories){
    const count=documents.filter(d=>!d.deletedAt&&d.category===category).length;
    const item=el('button','nav-item'+(activeCategory===category?' active':''));item.append('▧ ');
    item.append(el('span','',category));item.append(el('b','',String(count)));
    item.addEventListener('click',()=>setView('category',category));nav.append(item);
  }
  const uploadCategory=$('#uploadCategory');const previous=uploadCategory.value;uploadCategory.replaceChildren();
  categories.forEach(c=>{const option=document.createElement('option');option.value=c;option.textContent=c;uploadCategory.append(option);});
  if(categories.includes(previous))uploadCategory.value=previous;
  syncUnit();
}
function render(){
  const active=documents.filter(d=>!d.deletedAt),now=Date.now();
  $('#metricTotal').textContent=active.length;
  $('#metricWeek').textContent=active.filter(d=>now-d.createdAt<=7*86400000).length;
  $('#metricCategories').textContent=new Set(active.map(d=>d.category)).size;
  $('#metricFavorites').textContent=active.filter(d=>d.favorite).length;
  $('#storageCount').textContent=documents.length+' archivos';
  const bytes=documents.reduce((sum,d)=>sum+d.size,0);
  $('#storageBar').parentElement.hidden=true;
  const titles={all:'Mis documentos',recent:'Documentos recientes',favorites:'Mis favoritos',trash:'Papelera',category:activeCategory};
  const titles2={all:'Documentos',recent:'Recientes',favorites:'Favoritos',trash:'Papelera',category:activeCategory};
  $('#viewTitle').textContent=titles[view]||'Mis documentos';$('#breadcrumbCurrent').textContent=titles2[view]||'Documentos';
  $('#viewSubtitle').textContent=view==='trash'?'Recupera o elimina definitivamente tus archivos.':'Organiza y encuentra tus archivos en un solo lugar.';
  let items=documents.filter(d=>view==='trash'?Boolean(d.deletedAt):!d.deletedAt);
  if(view==='favorites')items=items.filter(d=>d.favorite);
  if(view==='recent')items=items.filter(d=>Date.now()-d.createdAt<=7*86400000);
  if(view==='category')items=items.filter(d=>d.category===activeCategory);
  const search=$('#searchInput').value.trim().toLocaleLowerCase('es');
  if(search)items=items.filter(d=>(d.name+' '+d.description+' '+d.category+' '+(d.unit||'')).toLocaleLowerCase('es').includes(search));
  const type=$('#typeFilter').value;if(type!=='all')items=items.filter(d=>fileType(d)===type);
  const sort=$('#sortSelect').value;
  items.sort(sort==='name'?(a,b)=>a.name.localeCompare(b.name,'es'):sort==='size'?(a,b)=>b.size-a.size:(a,b)=>b.createdAt-a.createdAt);
  $('#resultsCount').textContent=items.length;$('#fileTable').replaceChildren();
  const fragment=document.createDocumentFragment();items.forEach(doc=>fragment.append(renderRow(doc)));$('#fileTable').append(fragment);
  $('#emptyState').hidden=items.length>0;
  renderNavigation();
}
function renderRow(doc){
  const row=el('tr');const name=el('td');const wrap=el('div','file-name');const type=fileType(doc);
  wrap.append(el('span','file-icon '+type,icons[type]));
  const details=el('div');details.append(el('strong','',doc.name));if(doc.description)details.append(el('small','',doc.description));if(doc.uploadedBy)details.append(el('small','','Subido por: '+doc.uploadedBy));wrap.append(details);name.append(wrap);row.append(name);
  const category=el('td');category.append(el('span','tag',doc.category));if(doc.unit||units[doc.category]){const sub=el('div','',doc.unit||'Sin clasificar');sub.style.marginTop='8px';category.append(sub);}row.append(category);
  row.append(el('td','',dateLabel(doc.createdAt)));row.append(el('td','',formatSize(doc.size)));
  const favorite=el('td');
  if(!doc.deletedAt)favorite.append(button(doc.favorite?'★':'☆','Cambiar favorito',()=>manage(doc,'favorite',{favorite:!doc.favorite}),'favorite'+(doc.favorite?' is-favorite':'')));
  row.append(favorite);
  const actions=el('td'),group=el('div','actions');
  if(doc.deletedAt){
    group.append(button('↶','Restaurar',()=>manage(doc,'restore')));
    group.append(button('✕','Retirar del gestor y enviar a papelera de Drive',()=>{if(confirm('¿Retirar definitivamente del gestor y enviar a la papelera de Drive?'))manage(doc,'purge');}));
  }else{
    if(['application/pdf','image/png','image/jpeg','image/gif','image/webp'].includes(doc.mime))group.append(button('◉','Vista previa',()=>preview(doc)));
    group.append(button('↓','Descargar archivo',()=>download(doc)),button('✎','Editar',()=>editDoc(doc)),button('♻','Mover a papelera',()=>{if(confirm('¿Mover a la papelera del gestor?'))manage(doc,'trash');}));
  }
  actions.append(group);row.append(actions);return row;
}
async function manage(doc,action,extra={}){
 try{
 const configResponse=await fetch('central_upload.php',{cache:'no-store',credentials:'same-origin'});
 const config=await configResponse.json().catch(()=>null);
 if(!configResponse.ok||!config?.csrf)throw Error(config?.error||'No se pudo renovar la sesión del panel (HTTP '+configResponse.status+').');
 centralConfig.csrf=config.csrf;
 const r=await fetch('central_manage.php',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','X-CSRF-Token':centralConfig.csrf},body:JSON.stringify({id:doc.id,action,...extra})});
 const data=await r.json().catch(()=>null);
 if(!r.ok||!data?.ok)throw Error(data?.error||(r.status===403?'Acceso rechazado. Actualiza la página y vuelve a iniciar sesión.':'El servidor no confirmó la operación (HTTP '+r.status+'). Revisa el listado antes de reintentar.'));
 try{await refresh();toast('Operación completada');}catch(e){toast('Operación completada. Actualiza la página para ver el resultado.');}return true;
 }catch(e){toast(e.message||'No se pudo completar la operación');return false;}
}
async function preview(doc){
 try{const blob=await fetchOriginal(doc);const url=URL.createObjectURL(new Blob([blob],{type:doc.mime}));const dialog=$('#previewDialog');$('#previewName').textContent=doc.name;const frame=$('#previewFrame');frame.src=url;dialog.addEventListener('close',()=>{frame.src='about:blank';URL.revokeObjectURL(url);},{once:true});dialog.showModal();}catch(e){toast(e.message);}
}

async function fetchOriginal(doc){const r=await fetch('central_download.php?id='+encodeURIComponent(doc.id),{headers:{'X-CSRF-Token':centralConfig.csrf},cache:'no-store'});if(!r.ok)throw Error('No se pudo descargar: '+doc.name);const blob=await r.blob();if(blob.size!==doc.size)throw Error('Tamaño incorrecto: '+doc.name);return blob;}
async function download(doc){
 try{const url=URL.createObjectURL(await fetchOriginal(doc));
  const link=document.createElement('a');link.href=url;link.download=doc.name;document.body.append(link);link.click();link.remove();
  setTimeout(()=>URL.revokeObjectURL(url),60000);}catch(e){toast(e.message);}
}
function editDoc(doc){
 const dialog=$('#editDialog'),cat=$('#editCategory'),unit=$('#editUnit');
 $('#editName').value=doc.name;$('#editDescription').value=doc.description||'';
 cat.replaceChildren(...centralConfig.categories.map(c=>new Option(c.name,c.id)));cat.value=centralConfig.categories.find(c=>c.name===doc.category).id;
 function sync(){const options=centralConfig.units.filter(u=>String(u.category_id)===cat.value);unit.replaceChildren(new Option('Seleccionar…',''),...options.map(u=>new Option(u.name,u.id)));unit.required=!!options.length;$('#editUnitField').hidden=!options.length;unit.value=options.find(u=>u.name===doc.unit)?.id||'';}
 cat.onchange=sync;sync();
 $('#editForm').onsubmit=async e=>{e.preventDefault();const btn=$('#editSave');btn.disabled=true;try{if(await manage(doc,'edit',{name:$('#editName').value,description:$('#editDescription').value,category:cat.value,unit:unit.value}))dialog.close();}finally{btn.disabled=false;}};
 dialog.showModal();
}
function prepareUpload(files){
  selectedFiles=Array.from(files||[]);
  if(!selectedFiles.length)return;
  $('#selectedFiles').replaceChildren();
  for(const file of selectedFiles)$('#selectedFiles').append(el('div','',file.name+' · '+formatSize(file.size)));
  $('#uploadDescription').value='';$('#uploadStatus').textContent='';
  if(activeCategory&&categories.includes(activeCategory))$('#uploadCategory').value=activeCategory;
  syncUnit(true);$('#filePicker').value='';
  $('#uploadDialog').showModal();
}
async function saveUpload(){
  if(units[$('#uploadCategory').value]&&!$('#uploadUnit').value){$('#uploadStatus').textContent='Selecciona una escuela o área.';return;}
  const valid=selectedFiles.filter(f=>f.size<=MAX_BYTES);
  const invalid=selectedFiles.filter(f=>f.size>MAX_BYTES);
  if(!valid.length){$('#uploadStatus').textContent='Todos los archivos superan el límite de 25 MB.';return;}
  const saveButton=$('#saveFiles');saveButton.disabled=true;
  let saved=0;
  try{
    for(const file of valid){
      const item={id:'',name:file.name,mime:file.type||'application/octet-stream',size:file.size,file,category:$('#uploadCategory').value,unit:$('#uploadUnit').value,description:$('#uploadDescription').value.trim(),createdAt:Date.now(),uploadedBy:currentUser,favorite:false,deletedAt:null};
      try{const data=new FormData();data.append('file',file);data.append('user',currentUser);data.append('csrf',centralConfig.csrf);const c=centralConfig.categories.find(c=>c.name===item.category);data.append('category',c.id);const u=centralConfig.units.find(u=>String(u.category_id)===String(c.id)&&u.name===item.unit);if(u)data.append('unit',u.id);data.append('description',item.description);const response=await fetch('central_upload.php',{method:'POST',body:data});const result=await response.json();if(!response.ok||!result.ok)throw Error(result.error);saved++;}catch(error){$('#uploadStatus').textContent='No se pudo guardar todo. Revisa la conexión con el servidor.';break;}
    }
    if(saved){$('#uploadDialog').close();await refresh();toast(saved+' documento(s) guardado(s)'+(invalid.length?'; '+invalid.length+' exceden 25 MB':''));}
  }finally{saveButton.disabled=false;selectedFiles=[];$('#filePicker').value='';}
}
function syncUnit(reset=false){
 const category=$('#uploadCategory').value, options=units[category]||[],select=$('#uploadUnit'),previous=reset?'':select.value;
 $('#unitField').hidden=!options.length;$('#unitField').style.display=options.length?'block':'none';$('#unitLabel').textContent=category==='Académico'?'Escuela':category==='Internacionalización'?'Tipo de actividad':'Área administrativa';
 select.replaceChildren(new Option('Seleccionar…',''));options.forEach(x=>select.append(new Option(x,x)));select.value=options.includes(previous)?previous:'';
}
function selectedZipDocs(){return zipGroups.flatMap(g=>g.children.filter(c=>c.box.checked).flatMap(c=>c.docs));}
function updateZip(){
 for(const g of zipGroups){g.box.checked=g.children.every(c=>c.box.checked);g.box.indeterminate=!g.box.checked&&g.children.some(c=>c.box.checked);}
 const selected=selectedZipDocs();$('#zipSummary').textContent=selected.length+' documento(s) · '+formatSize(selected.reduce((n,d)=>n+d.size,0));$('#confirmZip').disabled=!selected.length;
}
function setZipAll(value){zipGroups.forEach(g=>g.children.forEach(c=>c.box.checked=value));updateZip();}
function checkLine(label,count,container,indent=false){const line=el('label');line.style.cssText='display:flex;align-items:center;gap:8px;padding:8px 0;'+(indent?'padding-left:24px;':'font-weight:700;');const box=document.createElement('input');box.type='checkbox';line.append(box,document.createTextNode(label+' ('+count+')'));container.append(line);return box;}
async function openZip(){
 try{zipDocs=(await getAllDocuments()).filter(d=>!d.deletedAt);zipGroups=[];const root=$('#zipOptions');root.replaceChildren();
 for(const category of new Set([...categories,...zipDocs.map(d=>d.category)])){
  const docs=zipDocs.filter(d=>d.category===category);if(!docs.length)continue;
  const section=el('section');section.style.cssText='border-bottom:1px solid #e4e9f1;padding:4px 0';root.append(section);
  const box=checkLine(category,docs.length,section),children=[];
  if(units[category]){for(const unit of [...units[category],'Sin clasificar']){const matching=docs.filter(d=>(units[category].includes(d.unit)?d.unit:'Sin clasificar')===unit);if(!matching.length)continue;const child=checkLine(unit,matching.length,section,true);children.push({box:child,docs:matching});child.addEventListener('change',updateZip);}}
  else{children.push({box,docs});}
  zipGroups.push({box,children});box.addEventListener('change',()=>{children.forEach(c=>c.box.checked=box.checked);updateZip();});
 }
 setZipAll(true);$('#exportDialog').showModal();
 }catch(e){toast(e.message);}
}
function setupEvents(){
  $('#uploadCategory').addEventListener('change',()=>syncUnit(true));
  $('#exportZip').addEventListener('click',openZip);
  $('#selectAllZip').addEventListener('click',()=>setZipAll(true));
  $('#clearZip').addEventListener('click',()=>setZipAll(false));
  $('#confirmZip').addEventListener('click',async()=>{const b=$('#confirmZip');const selected=selectedZipDocs();b.disabled=true;b.textContent='Generando ZIP…';try{await exportZip(selected,fetchOriginal);$('#exportDialog').close();toast('Consolidado generado');}catch(e){$('#zipSummary').textContent=e.message;}finally{b.textContent='Descargar ZIP';b.disabled=!selectedZipDocs().length;}});
  const picker=$('#filePicker');const openPicker=()=>picker.click();
  $('#uploadTop').addEventListener('click',openPicker);$('#uploadEmpty').addEventListener('click',openPicker);
  picker.addEventListener('change',()=>prepareUpload(picker.files));
  $('#saveFiles').addEventListener('click',saveUpload);
  const drop=$('#dropZone');
  drop.addEventListener('click',openPicker);drop.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();openPicker();}});
  ['dragenter','dragover'].forEach(name=>drop.addEventListener(name,event=>{event.preventDefault();drop.classList.add('dragover');}));
  ['dragleave','drop'].forEach(name=>drop.addEventListener(name,event=>{event.preventDefault();drop.classList.remove('dragover');}));
  drop.addEventListener('drop',event=>prepareUpload(event.dataTransfer.files));
  $('#searchInput').addEventListener('input',render);$('#typeFilter').addEventListener('change',render);$('#sortSelect').addEventListener('change',render);
  document.querySelectorAll('.nav-item[data-view]').forEach(item=>item.addEventListener('click',()=>setView(item.dataset.view)));
  $('#newCategory').addEventListener('click',()=>{$('#categoryName').value='';$('#categoryStatus').textContent='';$('#categoryDialog').showModal();});
  $('#categoryForm').addEventListener('submit',async event=>{
    if(event.submitter?.value!=='save')return;
    event.preventDefault();const name=$('#categoryName').value.trim();
    if(!name)return;if(categories.some(c=>c.toLocaleLowerCase('es')===name.toLocaleLowerCase('es'))){$('#categoryStatus').textContent='La categoría ya existe.';return;}
    categories.push(name);await put('settings',{key:'categories',value:categories});$('#categoryDialog').close();setView('category',name);toast('Categoría creada');
  });
}
async function init(){
  try{
    const response=await fetch('central_upload.php');if(!response.ok)throw Error('Servidor no disponible');centralConfig=await response.json();categories=centralConfig.categories.map(c=>c.name);for(const c of centralConfig.categories){const a=centralConfig.units.filter(u=>String(u.category_id)===String(c.id)).map(u=>u.name);if(a.length)units[c.name]=a;}setupEvents();await refresh();$('#newCategory').disabled=true;$('#exportZip').disabled=false;
  }catch(error){
    console.error(error);$('#viewSubtitle').textContent='No se puede acceder al servidor central. Verifica XAMPP.';
    $('#dropZone').style.pointerEvents='none';$('#uploadTop').disabled=true;toast('El servidor central no está disponible');
  }
}
function normalizeName(s){return s.trim().replace(/\s+/g,' ').normalize('NFC');}
async function intSession(action,name=''){
 const url='internacionalizacion_auth.php?api=1';const a=await fetch(url,{cache:'no-store'});if(!a.ok)throw Error('No se pudo acceder al servidor');const cfg=await a.json();const body=new URLSearchParams({csrf:cfg.csrf,auth_action:action,nombre:name});const b=await fetch(url,{method:'POST',body,cache:'no-store'});const result=await b.json();if(!b.ok||!result.ok)throw Error(result.error||'No se pudo identificar al usuario');return result;
}
async function enter(name){try{const u=await intSession('login',name);currentUser=u.nombre;sessionStorage.setItem('docupanel_user',currentUser);$('#currentUser').textContent=currentUser;$('#loginScreen').style.display='none';$('#dashboard').style.display='';if(!initialized){initialized=true;await init();}else await refresh();}catch(e){$('#loginError').textContent=e.message;}}
$('#loginForm').addEventListener('submit',async e=>{e.preventDefault();const name=normalizeName($('#loginName').value);if(!name)return;$('#loginError').textContent='';await enter(name);});
$('#logout').addEventListener('click',async()=>{try{await intSession('logout');sessionStorage.removeItem('docupanel_user');location.reload();}catch(e){toast('No se pudo cerrar la sesión. Intenta nuevamente.');}});
const savedUser=sessionStorage.getItem('docupanel_user');if(savedUser)enter(savedUser);
