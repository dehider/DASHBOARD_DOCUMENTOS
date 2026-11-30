# DocuPanel · Dashboard de Documentos

Dashboard responsive en español para **subir, clasificar, buscar, marcar como favoritos, descargar, editar y eliminar documentos**.

## Funcionalidades

- Carga de múltiples documentos, también por arrastrar y soltar.
- Archivos PDF, Office, imágenes y otros formatos hasta **25 MB por archivo**.
- Guardado persistente en **IndexedDB** del navegador, incluyendo los datos binarios de cada archivo.
- Dashboard con métricas de archivos activos, documentos de la última semana, categorías en uso y favoritos.
- Categorías personalizadas, búsqueda por nombre/descripción/categoría, filtros por tipo y ordenamiento.
- Descarga de archivos originales, papelera con restauración y eliminación definitiva.
- Interfaz responsive para escritorio, tablet y móvil.
- Sin dependencias, servidores ni credenciales para el modo local.

## Ejecutar

Abre el proyecto con un servidor HTTP local (por ejemplo, con `python -m http.server 8000` y luego `http://localhost:8000`) o publícalo con **GitHub Pages**. GitHub Pages → Settings → Pages → Deploy from a branch → `main` → `/` (root).

> **Importante:** esta primera versión almacena archivos en el navegador donde se suben. No los envía a GitHub, ni a un servidor, ni los sincroniza entre equipos. Los documentos pueden desaparecer al limpiar datos del navegador o si el navegador elimina almacenamiento bajo presión. No es adecuada como archivo central de documentación sensible, institucional o crítica. La papelera y la eliminación definitiva funcionan solo sobre ese almacén local.

## Para habilitar cargas multiusuario reales

Conectar el frontend a un backend con **autenticación y permisos** y a almacenamiento de objetos privado (por ejemplo, Supabase Storage, Amazon S3 o un servidor propio), con políticas de acceso, límites de subida, verificaciones de tipo y tamaño, copias de seguridad y registros de auditoría. Nunca poner claves administrativas en el JavaScript público. No usar GitHub Pages como receptor de uploads ni un repositorio público como almacén de documentación sensible.

## Archivos

- `index.html`: estructura y accesibilidad.
- `styles.css`: apariencia responsive.
- `app.js`: funciones y persistencia local (IndexedDB).

## Consolidado ZIP
El botón Descargar consolidado ZIP exporta todos los documentos activos del navegador, sin importar filtros. Incluye originales por categoría e inventario CSV UTF-8 compatible con Excel. Excluye papelera. Límite 500 MB por exportación. No requiere internet ni bibliotecas externas. La migración a PHP/MariaDB sigue pendiente.
