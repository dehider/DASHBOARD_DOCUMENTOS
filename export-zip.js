// ZIP STORE (sin compresión), sin dependencias externas.
const enc=new TextEncoder();
const table=Uint32Array.from({length:256},(_,n)=>{for(let i=0;i<8;i++)n=n&1?0xedb88320^(n>>>1):n>>>1;return n>>>0;});
function crc(bytes){let c=0xffffffff;for(const b of bytes)c=table[(c^b)&255]^(c>>>8);return (c^0xffffffff)>>>0;}
function header(n){const a=new Uint8Array(n),v=new DataView(a.buffer);return {a,w:(o,x)=>v.setUint16(o,x,true),d:(o,x)=>v.setUint32(o,x,true)};}
function safe(s){return String(s).replace(/[<>:"/\\|?*\x00-\x1f]/g,'_').replace(/^\.+|[. ]+$/g,'').slice(0,100)||'archivo';}
function csv(s){let v=String(s??'');if(/^[\s]*[=+@-]|^[\t\r\n]/.test(v))v="'"+v;return '"'+v.replace(/"/g,'""')+'"';}
export async function exportZip(docs,fetchOriginal){
 const active=docs.filter(d=>!d.deletedAt);
 if(!active.length)throw Error('No hay documentos activos para exportar.');
 if(active.length>=65535||active.reduce((n,d)=>n+d.size,0)>500*1024*1024)throw Error('El consolidado supera el límite de 500 MB de esta versión.');
 const rows=[['ID','Nombre','Categoría','Escuela / Área','Descripción','Formato','Tamaño (bytes)','Fecha de carga','Usuario declarado','Ruta en ZIP']];
 const parts=[],central=[];let offset=0,centralSize=0;
 async function add(path,blob){
  const name=enc.encode(path),bytes=new Uint8Array(await blob.arrayBuffer()),sum=crc(bytes),size=bytes.length;
  const l=header(30);l.d(0,0x04034b50);l.w(4,20);l.w(6,0x800);l.w(12,33);l.d(14,sum);l.d(18,size);l.d(22,size);l.w(26,name.length);
  const c=header(46);c.d(0,0x02014b50);c.w(4,20);c.w(6,20);c.w(8,0x800);c.w(14,33);c.d(16,sum);c.d(20,size);c.d(24,size);c.w(28,name.length);c.d(42,offset);
  parts.push(l.a,name,blob);central.push(c.a,name);offset+=30+name.length+size;centralSize+=46+name.length;
 }
 for(const d of active){
  const original=fetchOriginal?await fetchOriginal(d):d.file;
  if(!(original instanceof Blob))throw Error('No se encuentra el archivo original: '+d.name);
  const path='Documentos/'+safe(d.category)+'/'+(d.unit?safe(d.unit)+'/':(['Académico','Administrativo'].includes(d.category)?'Sin clasificar/':''))+safe(d.id)+'_'+safe(d.name);
  await add(path,original);rows.push([d.id,d.name,d.category,d.unit||'',d.description,d.mime,d.size,new Date(d.createdAt).toISOString(),d.uploadedBy||'Sin registrar',path]);
 }
 await add('Consolidado.csv',new Blob(['\ufeff'+rows.map(r=>r.map(csv).join(';')).join('\r\n')],{type:'text/csv;charset=utf-8'}));
 const end=header(22);end.d(0,0x06054b50);end.w(8,active.length+1);end.w(10,active.length+1);end.d(12,centralSize);end.d(16,offset);
 const url=URL.createObjectURL(new Blob([...parts,...central,end.a],{type:'application/zip'}));const a=document.createElement('a');a.href=url;a.download='Consolidado_documental_'+new Date().toISOString().slice(0,10)+'.zip';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
}
