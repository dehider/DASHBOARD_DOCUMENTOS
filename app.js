import {exportZip} from './export-zip.js';
// Local-first dashboard: persistent data lives in this browser's IndexedDB.
const DB_NAME = 'docupanel_documents_v1';
const DB_VERSION = 1;
const MAX_BYTES = 25 * 1024 * 1024;
const defaultCategories = ['General','Administrativo','Académico','Financiero','Contratos','Otros'];
const $ = selector => document.querySelector(selector);
let db;
let documents = [];
let categories = [...defaultCategories];
let view = 'all';
let activeCategory = null;
let selectedFiles = [];
let toastTimer;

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
function getAllDocuments(){return requestToPromise(store('documents').getAll());}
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
}
function render(){
  const active=documents.filter(d=>!d.deletedAt),now=Date.now();
  $('#metricTotal').textContent=active.length;
  $('#metricWeek').textContent=active.filter(d=>now-d.createdAt<=7*86400000).length;
  $('#metricCategories').textContent=new Set(active.map(d=>d.category)).size;
  $('#metricFavorites').textContent=active.filter(d=>d.favorite).length;
  $('#storageCount').textContent=documents.length+' archivos';
  const bytes=documents.reduce((sum,d)=>sum+d.size,0);
  $('#storageBar').style.width=Math.min(100,bytes/(250*1048576)*100)+'%';
  const titles={all:'Mis documentos',recent:'Documentos recientes',favorites:'Mis favoritos',trash:'Papelera',category:activeCategory};
  const titles2={all:'Documentos',recent:'Recientes',favorites:'Favoritos',trash:'Papelera',category:activeCategory};
  $('#viewTitle').textContent=titles[view]||'Mis documentos';$('#breadcrumbCurrent').textContent=titles2[view]||'Documentos';
  $('#viewSubtitle').textContent=view==='trash'?'Recupera o elimina definitivamente tus archivos.':'Organiza y encuentra tus archivos en un solo lugar.';
  let items=documents.filter(d=>view==='trash'?Boolean(d.deletedAt):!d.deletedAt);
  if(view==='favorites')items=items.filter(d=>d.favorite);
  if(view==='recent')items=items.filter(d=>Date.now()-d.createdAt<=7*86400000);
  if(view==='category')items=items.filter(d=>d.category===activeCategory);
  const search=$('#searchInput').value.trim().toLocaleLowerCase('es');
  if(search)items=items.filter(d=>(d.name+' '+d.description+' '+d.category).toLocaleLowerCase('es').includes(search));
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
  const details=el('div');details.append(el('strong','',doc.name));if(doc.description)details.append(el('small','',doc.description));wrap.append(details);name.append(wrap);row.append(name);
  const category=el('td');category.append(el('span','tag',doc.category));row.append(category);
  row.append(el('td','',dateLabel(doc.createdAt)));row.append(el('td','',formatSize(doc.size)));
  const favorite=el('td');
  if(!doc.deletedAt)favorite.append(button(doc.favorite?'★':'☆',doc.favorite?'Quitar de favoritos':'Añadir a favoritos',async()=>{doc.favorite=!doc.favorite;await put('documents',doc);await refresh();},'favorite'+(doc.favorite?' is-favorite':'')));
  row.append(favorite);
  const actions=el('td');const group=el('div','actions');
  if(doc.deletedAt){
    group.append(button('↶','Restaurar documento',async()=>{doc.deletedAt=null;await put('documents',doc);await refresh();toast('Documento restaurado');}));
    group.append(button('✕','Eliminar definitivamente',async()=>{if(!confirm('¿Eliminar definitivamente este documento? Esta acción no se puede deshacer.'))return;await remove('documents',doc.id);await refresh();toast('Documento eliminado definitivamente');}));
  }else{
    group.append(button('↓','Descargar archivo',()=>download(doc)));
    group.append(button('✎','Editar categoría y descripción',()=>editDoc(doc)));
    group.append(button('♻','Mover a papelera',async()=>{if(!confirm('¿Mover este documento a la papelera?'))return;doc.deletedAt=Date.now();await put('documents',doc);await refresh();toast('Documento movido a la papelera');}));
  }
  actions.append(group);row.append(actions);return row;
}
function download(doc){
  const url=URL.createObjectURL(doc.file);
  const link=document.createElement('a');link.href=url;link.download=doc.name;document.body.append(link);link.click();link.remove();
  setTimeout(()=>URL.revokeObjectURL(url),1000);
}
async function editDoc(doc){
  const category=prompt('Categoría:\n'+categories.join(' | '),doc.category);
  if(category===null)return;
  if(!categories.includes(category.trim())){toast('Selecciona una categoría existente');return;}
  const description=prompt('Descripción (opcional):',doc.description||'');
  if(description===null)return;
  doc.category=category.trim();doc.description=description.trim().slice(0,180);
  await put('documents',doc);await refresh();toast('Documento actualizado');
}
function prepareUpload(files){
  selectedFiles=Array.from(files||[]);
  if(!selectedFiles.length)return;
  $('#selectedFiles').replaceChildren();
  for(const file of selectedFiles)$('#selectedFiles').append(el('div','',file.name+' · '+formatSize(file.size)));
  $('#uploadDescription').value='';$('#uploadStatus').textContent='';
  $('#uploadDialog').showModal();
}
async function saveUpload(){
  const valid=selectedFiles.filter(f=>f.size<=MAX_BYTES);
  const invalid=selectedFiles.filter(f=>f.size>MAX_BYTES);
  if(!valid.length){$('#uploadStatus').textContent='Todos los archivos superan el límite de 25 MB.';return;}
  const saveButton=$('#saveFiles');saveButton.disabled=true;
  let saved=0;
  try{
    for(const file of valid){
      const item={id:crypto.randomUUID(),name:file.name,mime:file.type||'application/octet-stream',size:file.size,file,category:$('#uploadCategory').value,description:$('#uploadDescription').value.trim(),createdAt:Date.now(),favorite:false,deletedAt:null};
      try{await put('documents',item);saved++;}catch(error){$('#uploadStatus').textContent='No se pudo guardar todo. Revisa el espacio disponible en este navegador.';break;}
    }
    if(saved){$('#uploadDialog').close();await refresh();toast(saved+' documento(s) guardado(s)'+(invalid.length?'; '+invalid.length+' exceden 25 MB':''));}
  }finally{saveButton.disabled=false;selectedFiles=[];$('#filePicker').value='';}
}
function setupEvents(){
  $('#exportZip').addEventListener('click',async()=>{const b=$('#exportZip');b.disabled=true;const old=b.textContent;b.textContent='Generando ZIP…';try{await exportZip(await getAllDocuments());toast('Consolidado generado');}catch(e){toast(e.message);}finally{b.disabled=false;b.textContent=old;}});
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
    if(!window.indexedDB)throw Error('IndexedDB no disponible');
    db=await openDB();
    const settings=await getSettings();if(settings?.value?.length)categories=settings.value;
    setupEvents();await refresh();
  }catch(error){
    console.error(error);$('#viewSubtitle').textContent='No se puede acceder al almacenamiento del navegador. Usa HTTPS o localhost y permite el almacenamiento local.';
    $('#dropZone').style.pointerEvents='none';$('#uploadTop').disabled=true;toast('El almacenamiento local no está disponible');
  }
}
init();