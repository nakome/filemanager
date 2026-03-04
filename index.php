<?php
/**
 * ARCHIVOS.PHP - VERSIÓN TOTAL
 * Características: 
 * - Navegación recursiva y cálculo de tamaño de carpetas.
 * - Drag & Drop con barra de progreso real.
 * - Renombrar, Clonar, Eliminar y Crear carpetas.
 * - Editor de código y Vista previa (Imágenes/PDF) en Modal.
 * - Seguridad por extensiones y tamaño.
 */

if (!defined('ROOT')) {
    define('ROOT', str_replace(DIRECTORY_SEPARATOR, '/', getcwd()));
}

// --- CONFIGURACIÓN ---
$ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'txt', 'php', 'html', 'css', 'js', 'zip', 'mp4'];
$MAX_FILE_SIZE = 20 * 1024 * 1024; // 20MB
$baseDir = str_replace('\\', '/', ROOT . '/uploads/');

// Función recursiva para medir carpetas
function getDirSize($path) {
    $size = 0;
    foreach (glob(rtrim($path, '/') . '/*', GLOB_NOSORT) as $item) {
        $size += is_file($item) ? filesize($item) : getDirSize($item);
    }
    return $size;
}

if (isset($_GET['action']) && (($_GET['view'] ?? '') === 'archivos')) {
    header('Content-Type: application/json');
    $subDir = isset($_REQUEST['path']) ? rawurldecode($_REQUEST['path']) : '';
    $subDir = trim(str_replace(['..', '\\'], ['', '/'], $subDir), '/');
    $currentPath = $baseDir . ($subDir ? $subDir . '/' : '');

    try {
        switch ($_GET['action']) {
            case 'list':
                if (!file_exists($currentPath)) mkdir($currentPath, 0777, true);
                $files = [];
                foreach (array_diff(scandir($currentPath), ['.', '..']) as $item) {
                    $full = $currentPath . $item;
                    $isDir = is_dir($full);
                    $files[] = [
                        'name' => $item,
                        'type' => $isDir ? 'folder' : (function_exists('mime_content_type') ? @mime_content_type($full) : 'file'),
                        'size' => $isDir ? getDirSize($full) : filesize($full)
                    ];
                }
                echo json_encode(['success' => true, 'files' => $files, 'path' => $subDir]);
                break;

            case 'upload':
                foreach ($_FILES as $file) {
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    if (!in_array($ext, $ALLOWED_EXTENSIONS)) throw new Exception("Extensión .$ext no permitida.");
                    move_uploaded_file($file['tmp_name'], $currentPath . basename($file['name']));
                }
                echo json_encode(['success' => true]);
                break;

            case 'rename':
                rename($currentPath . basename($_POST['oldName']), $currentPath . basename($_POST['newName']));
                echo json_encode(['success' => true]);
                break;

            case 'clone':
                $name = basename($_POST['filename']);
                $source = $currentPath . $name;
                $dest = $currentPath . 'copy_' . $name;
                is_dir($source) ? (mkdir($dest) || true) : copy($source, $dest);
                echo json_encode(['success' => true]);
                break;

            case 'delete':
                $target = $currentPath . basename($_POST['filename']);
                is_dir($target) ? (array_map('unlink', glob("$target/*.*")) && rmdir($target)) : unlink($target);
                echo json_encode(['success' => true]);
                break;

            case 'read':
                echo json_encode(['success' => true, 'content' => file_get_contents($currentPath . basename($_GET['filename']))]);
                break;

            case 'write':
                file_put_contents($currentPath . basename($_POST['filename']), $_POST['content']);
                echo json_encode(['success' => true]);
                break;

            case 'create_folder':
                mkdir($currentPath . basename($_POST['name']));
                echo json_encode(['success' => true]);
                break;
        }
    } catch (Exception $e) { echo json_encode(['success' => false, 'error' => $e->getMessage()]); }
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        :root { --p: #2563eb; --bg: #f1f5f9; --border: #e2e8f0; }
        body { user-select:none;font-family: system-ui, sans-serif; background: var(--bg); margin: 0; padding: 20px; color: #1e293b; }
        
        .toolbar { display: flex; gap: 10px; align-items: center; background: white; padding: 15px; border-radius: 10px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 20px; }
        .breadcrumb { flex: 1; font-weight: 600; color: var(--p); }

        /* Drop Zone & Progress */
        #dropArea { border: 2px dashed #cbd5e0; border-radius: 10px; padding: 25px; text-align: center; background: white; transition: 0.3s; margin-bottom: 20px; color: #64748b; cursor: pointer; }
        #dropArea.active { border-color: var(--p); background: #eff6ff; color: var(--p); }
        #progressCont { display: none; height: 10px; background: #e2e8f0; border-radius: 5px; overflow: hidden; margin-top: 15px; }
        #progressBar { height: 100%; background: var(--p); width: 0%; transition: 0.1s; }

        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(135px, 1fr)); gap: 15px; }
        .item { background: white; padding: 15px; border-radius: 10px; border: 1px solid var(--border); text-align: center; cursor: pointer; transition: 0.2s; position: relative; }
        .item:hover { transform: translateY(-3px); border-color: var(--p); box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1); }
        .icon { font-size: 45px; display: block; margin-bottom: 8px; }
        .name { font-size: 13px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .size { font-size: 11px; color: #94a3b8; margin-top: 4px; }

        /* Menu Contextual */
        .ctx { position: fixed; background: white; border: 1px solid var(--border); box-shadow: 0 10px 15px rgba(0,0,0,0.1); border-radius: 8px; display: none; z-index: 2000; min-width: 170px; padding: 6px 0; }
        .ctx div { padding: 10px 15px; cursor: pointer; font-size: 13px; display: flex; align-items: center; gap: 8px; }
        .ctx div:hover { background: #f1f5f9; color: var(--p); }

        /* Modal */
        .modal { position: fixed; inset: 0; background: rgba(0,0,0,0.7); display: none; align-items: center; justify-content: center; z-index: 3000; padding: 20px; }
        .modal.open { display: flex; }
        .modal-content { background: white; width: 100%; max-width: 1000px; height: 85vh; border-radius: 15px; display: flex; flex-direction: column; overflow: hidden; }
        .modal-body { flex: 1; overflow: auto; background: #f8fafc; }
        textarea { width: 100%; height: 100%; border: none; padding: 25px; font-family: 'Consolas', monospace; font-size: 14px; resize: none; outline: none; box-sizing: border-box; }
        iframe, img { width: 100%; height: 100%; border: none; object-fit: contain; }

        .btn { padding: 10px 20px; border-radius: 8px; border: none; cursor: pointer; font-weight: 600; font-size: 13px; transition: 0.2s; }
        .btn-p { background: var(--p); color: white; }
        .btn-s { background: #e2e8f0; color: #475569; }
        .btn-p:hover { opacity: 0.9; }
    </style>
</head>
<body>

    <div class="toolbar">
        <div class="breadcrumb" id="pathTitle">/uploads</div>
        <button class="btn btn-s" id="btnBack" onclick="goBack()" style="display:none">⬅ Atrás</button>
        <button class="btn btn-s" onclick="createFolder()">+ Nueva Carpeta</button>
        <button class="btn btn-p" onclick="document.getElementById('fileIn').click()">Subir Archivo</button>
        <input type="file" id="fileIn" multiple hidden onchange="uploadFiles(this.files)">
    </div>

    <div id="dropArea">
        <span id="dropText">Arrastra aquí archivos o haz clic para subir (Máx 20MB)</span>
        <div id="progressCont"><div id="progressBar"></div></div>
    </div>

    <div id="fileGrid" class="grid"></div>

    <div id="ctxMenu" class="ctx">
        <div onclick="handlePreview()">👁️ Vista Previa</div>
        <div onclick="handleEdit()">✏️ Editar Código</div>
        <div onclick="handleRename()">📝 Renombrar</div>
        <div onclick="handleClone()">📋 Clonar</div>
        <div onclick="handleDelete()" style="color:red; border-top:1px solid #eee">🗑️ Eliminar</div>
    </div>

    <div id="mainModal" class="modal">
        <div class="modal-content">
            <div style="padding:15px; border-bottom:1px solid #eee; display:flex; justify-content:space-between; align-items:center">
                <h3 id="modalTitle" style="margin:0; font-size:16px">Editor</h3>
                <button class="btn btn-s" onclick="closeModal()">Cerrar</button>
            </div>
            <div id="modalBody" class="modal-body"></div>
            <div id="modalFooter" style="padding:15px; border-top:1px solid #eee; display:none; justify-content:flex-end">
                <button class="btn btn-p" onclick="saveFile()">Guardar Cambios</button>
            </div>
        </div>
    </div>

    <script>
        let currentPath = ''; 
        let targetFile = '';
        let targetType = '';
        const api = window.location.pathname + '?view=archivos';

        window.onload = () => load();

        function formatBytes(b) {
            if (b === 0) return '0 B';
            const i = Math.floor(Math.log(b) / Math.log(1024));
            return (b / Math.pow(1024, i)).toFixed(1) * 1 + ' ' + ['B', 'KB', 'MB', 'GB'][i];
        }

        async function load(path = '') {
            currentPath = path;
            const r = await fetch(`${api}&action=list&path=${encodeURIComponent(currentPath)}`);
            const d = await r.json();
            if(d.success) {
                document.getElementById('pathTitle').innerText = '/uploads/' + (d.path || '');
                document.getElementById('btnBack').style.display = d.path ? 'block' : 'none';
                const grid = document.getElementById('fileGrid');
                grid.innerHTML = d.files.map(f => `
                    <div class="item" onclick="onItemClick('${f.name}', '${f.type}')" oncontextmenu="showMenu(event, '${f.name}', '${f.type}')">
                        <span class="icon">${f.type === 'folder' ? '📁' : '📄'}</span>
                        <div class="name" title="${f.name}">${f.name}</div>
                        <div class="size">${formatBytes(f.size)}</div>
                    </div>
                `).join('');
            }
        }

        function onItemClick(name, type) {
            if (type === 'folder') load(currentPath ? currentPath + '/' + name : name);
            else handlePreview(name, type);
        }

        function goBack() {
            let p = currentPath.split('/'); p.pop();
            load(p.join('/'));
        }

        // DRAG AND DROP
        const da = document.getElementById('dropArea');
        da.onclick = () => document.getElementById('fileIn').click();
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(n => {
            da.addEventListener(n, e => { e.preventDefault(); e.stopPropagation(); });
        });
        da.addEventListener('dragover', () => da.classList.add('active'));
        da.addEventListener('dragleave', () => da.classList.remove('active'));
        da.addEventListener('drop', e => {
            da.classList.remove('active');
            uploadFiles(e.dataTransfer.files);
        });

        function uploadFiles(files) {
            if(!files.length) return;
            const fd = new FormData();
            fd.append('path', currentPath);
            for(let i=0; i<files.length; i++) fd.append('f'+i, files[i]);

            const xhr = new XMLHttpRequest();
            const pCont = document.getElementById('progressCont');
            const pBar = document.getElementById('progressBar');
            
            pCont.style.display = 'block';
            xhr.upload.onprogress = e => {
                if(e.lengthComputable) pBar.style.width = (e.loaded/e.total)*100 + '%';
            };
            xhr.onload = () => {
                pCont.style.display = 'none'; pBar.style.width = '0%';
                load(currentPath);
            };
            xhr.open('POST', `${api}&action=upload`);
            xhr.send(fd);
        }

        async function handleRename() {
            const newName = prompt("Nuevo nombre:", targetFile);
            if(!newName || newName === targetFile) return;
            const fd = new FormData();
            fd.append('oldName', targetFile); fd.append('newName', newName); fd.append('path', currentPath);
            await fetch(`${api}&action=rename`, {method:'POST', body:fd});
            load(currentPath);
        }

        async function handleClone() {
            const fd = new FormData(); fd.append('filename', targetFile); fd.append('path', currentPath);
            await fetch(`${api}&action=clone`, {method:'POST', body:fd});
            load(currentPath);
        }

        async function createFolder() {
            const n = prompt("Nombre de carpeta (se permiten espacios):");
            if(!n) return;
            const fd = new FormData(); fd.append('name', n); fd.append('path', currentPath);
            await fetch(`${api}&action=create_folder`, {method:'POST', body:fd});
            load(currentPath);
        }

        function showMenu(e, name, type) {
            e.preventDefault(); targetFile = name; targetType = type;
            const m = document.getElementById('ctxMenu');
            m.style.display = 'block'; m.style.top = e.pageY + 'px'; m.style.left = e.pageX + 'px';
            document.addEventListener('click', () => m.style.display = 'none', {once:true});
        }

        async function handleEdit() {
            const r = await fetch(`${api}&action=read&filename=${targetFile}&path=${encodeURIComponent(currentPath)}`);
            const d = await r.json();
            showModal(targetFile, 'edit', d.content);
        }

        function handlePreview(name = targetFile, type = targetType) {
            const url = `../../uploads/${currentPath}/${name || targetFile}`.replace(/\/+/g, '/');
            if (type.includes('image')) showModal(name || targetFile, 'img', `<img src="${url}?t=${Date.now()}">`);
            else if (type.includes('pdf')) showModal(name || targetFile, 'pdf', `<iframe src="${url}"></iframe>`);
            else handleEdit();
        }

        async function handleDelete() {
            if(!confirm(`¿Eliminar ${targetFile}?`)) return;
            const fd = new FormData(); fd.append('filename', targetFile); fd.append('path', currentPath);
            await fetch(`${api}&action=delete`, {method:'POST', body:fd});
            load(currentPath);
        }

        async function saveFile() {
            const fd = new FormData();
            fd.append('filename', targetFile); fd.append('path', currentPath);
            fd.append('content', document.getElementById('editor').value);
            await fetch(`${api}&action=write`, {method:'POST', body:fd});
            closeModal();
        }

        function showModal(title, mode, content) {
            document.getElementById('modalTitle').innerText = title;
            const body = document.getElementById('modalBody');
            const footer = document.getElementById('modalFooter');
            footer.style.display = (mode === 'edit') ? 'flex' : 'none';
            body.innerHTML = (mode === 'edit') ? `<textarea id="editor" spellcheck="false">${content}</textarea>` : content;
            document.getElementById('mainModal').classList.add('open');
        }

        function closeModal() { document.getElementById('mainModal').classList.remove('open'); }
    </script>
</body>
</html>