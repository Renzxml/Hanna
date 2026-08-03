<?php
// ============================================================
//  Admin Upload Page
// ============================================================

define('ADMIN_PASSWORD', 'renz1234');
define('MEDIA_DIR',      __DIR__ . '/media/');
define('SESSION_KEY',    'lladmin_auth');
define('INDEX_FILE',     __DIR__ . '/index.html');

session_start();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if ($_POST['password'] === ADMIN_PASSWORD) {
        $_SESSION[SESSION_KEY] = true;
    } else {
        $error = 'Wrong password.';
    }
}
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin.php');
    exit;
}
$authed = !empty($_SESSION[SESSION_KEY]);

// ── Helpers ──────────────────────────────────────────────────
function currentFile(string $slot): ?string {
    $exts = ['jpg','jpeg','png','webp','mp4','webm','mov'];
    foreach ($exts as $e) {
        $f = MEDIA_DIR . $slot . '.' . $e;
        if (file_exists($f)) return $slot . '.' . $e;
    }
    return null;
}

function slotFileSize(string $slot): string {
    $f = currentFile($slot);
    if (!$f) return '';
    $bytes = filesize(MEDIA_DIR . $f);
    return $bytes > 1048576
        ? round($bytes/1048576, 1) . ' MB'
        : round($bytes/1024) . ' KB';
}

// Scan media dir for all gallery*.jpg files
function getGallerySlots(): array {
    $slots = [];
    $i = 1;
    while (file_exists(MEDIA_DIR . 'gallery' . $i . '.jpg')) {
        $slots[] = 'gallery' . $i;
        $i++;
    }
    return $slots;
}

// Save image via GD
function saveAsJpg(string $tmpPath, string $ext, string $destJpg): bool {
    if (extension_loaded('gd')) {
        $src = match($ext) {
            'jpg','jpeg' => @imagecreatefromjpeg($tmpPath),
            'png'        => @imagecreatefrompng($tmpPath),
            'webp'       => @imagecreatefromwebp($tmpPath),
            'gif'        => @imagecreatefromgif($tmpPath),
            default      => false,
        };
        if ($src) {
            $w = imagesx($src); $h = imagesy($src);
            $out = imagecreatetruecolor($w, $h);
            imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
            imagecopy($out, $src, 0, 0, 0, 0, $w, $h);
            imagejpeg($out, $destJpg, 88);
            imagedestroy($src); imagedestroy($out);
            return true;
        }
    }
    // fallback: just move
    return move_uploaded_file($tmpPath, $destJpg);
}

// Rebuild the gallery slides block in index.html
function rebuildGalleryInIndex(): void {
    if (!file_exists(INDEX_FILE)) return;
    $html = file_get_contents(INDEX_FILE);

    $slots = getGallerySlots();
    if (empty($slots)) return;

    $slides = '';
    foreach ($slots as $slot) {
        $slides .= '            <div class="gallery-slide">' . "\n";
        $slides .= '              <img src="media/' . $slot . '.jpg" alt="' . $slot . '" onerror="this.parentElement.classList.add(\'slide-no-img\')" />' . "\n";
        $slides .= '            </div>' . "\n";
    }

    // Replace everything between the carousel div tags
    $pattern = '/(<!-- The carousel track -->.*?<div class="gallery-carousel" id="galleryCarousel">).*?(<\/div>\s*\n\s*<div class="gallery-dots")/s';
    $replacement = "$1\n$slides          $2";
    $new = preg_replace($pattern, $replacement, $html);
    if ($new && $new !== $html) {
        file_put_contents(INDEX_FILE, $new);
    }
}

// ── Handle upload ─────────────────────────────────────────────
$photoSlots = ['photo1','photo2','photo3','photo4'];
$videoSlots = ['video1'];
$thumbSlots = ['video-thumb'];
$messages   = [];

if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['password'])) {

    // Handle gallery multi-upload (file input name="gallery_new[]")
    if (!empty($_FILES['gallery_new']['name'][0])) {
        $existing = count(getGallerySlots());
        $files    = $_FILES['gallery_new'];
        $count    = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
            $existing++;
            $slot    = 'gallery' . $existing;
            $origExt = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
            $dest    = MEDIA_DIR . $slot . '.jpg';
            if (saveAsJpg($files['tmp_name'][$i], $origExt, $dest)) {
                $messages[] = ['ok', "$slot uploaded ✓"];
            } else {
                $existing--; // roll back counter
                $messages[] = ['error', "Could not save {$files['name'][$i]}"];
            }
        }
        rebuildGalleryInIndex();
    }

    // Handle delete gallery slot
    if (!empty($_POST['delete_gallery'])) {
        $del = basename($_POST['delete_gallery']);
        $f   = MEDIA_DIR . $del . '.jpg';
        if (file_exists($f)) {
            unlink($f);
            // Renumber remaining slots
            $remaining = getGallerySlots();
            foreach ($remaining as $idx => $s) {
                $newName = MEDIA_DIR . 'gallery' . ($idx + 1) . '.jpg';
                rename(MEDIA_DIR . $s . '.jpg', $newName . '.tmp');
            }
            foreach ($remaining as $idx => $s) {
                rename(MEDIA_DIR . 'gallery' . ($idx + 1) . '.jpg' . '.tmp',
                       MEDIA_DIR . 'gallery' . ($idx + 1) . '.jpg');
            }
            $messages[] = ['ok', "$del deleted and gallery renumbered ✓"];
            rebuildGalleryInIndex();
        }
    }

    // Handle single photo / video / thumb slots
    foreach ($_FILES as $slot => $f) {
        if ($slot === 'gallery_new') continue;
        if (is_array($f['error'])) continue;
        if ($f['error'] === UPLOAD_ERR_NO_FILE) continue;
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $messages[] = ['error', "$slot: upload error ({$f['error']})"];
            continue;
        }

        $tmpPath = $f['tmp_name'];
        $ext     = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));

        if (in_array($slot, $videoSlots)) {
            if (!in_array($ext, ['mp4','webm','mov'])) {
                $messages[] = ['error', "$slot: only MP4/WEBM/MOV allowed"];
                continue;
            }
            $dest = MEDIA_DIR . $slot . '.mp4';
            if (move_uploaded_file($tmpPath, $dest))
                $messages[] = ['ok', "$slot saved ✓"];
            continue;
        }

        if (!in_array($ext, ['jpg','jpeg','png','webp','gif'])) {
            $messages[] = ['error', "$slot: unsupported format ($ext)"];
            continue;
        }

        if (saveAsJpg($tmpPath, $ext, MEDIA_DIR . $slot . '.jpg'))
            $messages[] = ['ok', "$slot saved as $slot.jpg ✓"];
        else
            $messages[] = ['error', "$slot: could not save. Try a JPG."];
    }
}

$gallerySlots = getGallerySlots();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Upload Manager</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Segoe UI', system-ui, sans-serif; background: #fdf6e3; min-height: 100vh; padding: 2rem 1rem; }
    .container { max-width: 900px; margin: 0 auto; }
    h1 { font-size: 1.8rem; color: #7a5230; margin-bottom: 0.3rem; }
    .subtitle { color: #999; font-size: 0.9rem; margin-bottom: 2rem; }

    .login-card { background:#fff; border-radius:12px; padding:2.5rem; max-width:360px; margin:4rem auto; box-shadow:0 4px 24px rgba(0,0,0,.1); text-align:center; }
    .login-card h2 { color:#7a5230; margin-bottom:1.2rem; }
    .login-card input[type=password] { width:100%; padding:.7rem 1rem; border:1.5px solid #d4a96a; border-radius:8px; font-size:1rem; margin-bottom:1rem; outline:none; }
    .login-card input:focus { border-color:#c97b3a; }
    .btn-login { width:100%; background:linear-gradient(135deg,#c97b3a,#e8a84a); color:#fff; border:none; border-radius:8px; padding:.75rem; font-size:1rem; cursor:pointer; }
    .error-msg { color:#c0392b; font-size:.9rem; margin-top:.5rem; }

    .msg { border-radius:8px; padding:.6rem 1rem; margin-bottom:.5rem; font-size:.9rem; }
    .msg.ok    { background:#e8f5e9; color:#2e7d32; border-left:4px solid #4caf50; }
    .msg.error { background:#fdecea; color:#c62828; border-left:4px solid #ef5350; }

    .section-title { font-size:1.1rem; font-weight:600; color:#7a5230; margin:2rem 0 1rem; padding-bottom:.4rem; border-bottom:2px dashed #d4a96a; }
    .note { font-size:.82rem; color:#999; margin-top:.4rem; }

    .slots-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(190px,1fr)); gap:1rem; }
    .slot-card { background:#fff; border:1.5px solid #e0cfa8; border-radius:10px; overflow:hidden; box-shadow:0 2px 8px rgba(0,0,0,.06); transition:box-shadow .2s; }
    .slot-card:hover { box-shadow:0 4px 16px rgba(0,0,0,.12); }
    .slot-preview { width:100%; height:140px; object-fit:cover; display:block; background:#f0e8d5; }
    .slot-preview-empty { width:100%; height:140px; background:linear-gradient(135deg,#f0e8d5,#e8dfc8); display:flex; align-items:center; justify-content:center; font-size:2.5rem; color:#c9a96a; }
    video.slot-preview { background:#1a1a1a; }
    .slot-info { padding:.7rem .8rem .9rem; }
    .slot-name { font-weight:600; font-size:.9rem; color:#5a3a1a; margin-bottom:.2rem; }
    .slot-current { font-size:.75rem; color:#aaa; margin-bottom:.6rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }

    .file-input-label { display:block; background:#fdf6e3; border:1.5px dashed #d4a96a; border-radius:6px; padding:.45rem .5rem; text-align:center; font-size:.8rem; color:#a07030; cursor:pointer; transition:background .2s; }
    .file-input-label:hover { background:#fce8b0; }
    .file-input-label input[type=file] { display:none; }
    .chosen-name { font-size:.72rem; color:#888; margin-top:.3rem; text-align:center; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }

    /* Gallery add zone */
    .gallery-add-zone { border:2.5px dashed #d4a96a; border-radius:10px; padding:2rem; text-align:center; background:#fffdf5; cursor:pointer; transition:background .2s; margin-bottom:1rem; }
    .gallery-add-zone:hover, .gallery-add-zone.drag-over { background:#fce8b0; }
    .gallery-add-zone input[type=file] { display:none; }
    .gallery-add-zone .add-icon { font-size:2.5rem; display:block; margin-bottom:.5rem; }
    .gallery-add-zone p { color:#a07030; font-size:.9rem; }

    /* Delete button on gallery card */
    .btn-delete { display:block; width:100%; margin-top:.4rem; padding:.3rem; background:#fdecea; color:#c62828; border:1px solid #ef9090; border-radius:6px; font-size:.75rem; cursor:pointer; }
    .btn-delete:hover { background:#fbd0ce; }

    .btn-upload { display:block; width:100%; margin-top:1.5rem; padding:.8rem; background:linear-gradient(135deg,#c97b3a,#e8a84a); color:#fff; border:none; border-radius:8px; font-size:1rem; font-weight:600; cursor:pointer; transition:opacity .2s; }
    .btn-upload:hover { opacity:.9; }

    .topbar { display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem; }
    .logout-link { font-size:.85rem; color:#c97b3a; text-decoration:none; }
    .logout-link:hover { text-decoration:underline; }
    .view-site { font-size:.85rem; color:#6b8f4e; text-decoration:none; margin-right:1rem; }
    .view-site:hover { text-decoration:underline; }

    #convertStatus { text-align:center; font-size:.9rem; color:#7a5230; margin-top:.5rem; min-height:1.2em; }
  </style>
</head>
<body>
<div class="container">

<?php if (!$authed): ?>
  <div class="login-card">
    <h2>&#x1F510; Admin Login</h2>
    <form method="POST">
      <input type="password" name="password" placeholder="Enter password" autofocus />
      <button type="submit" class="btn-login">Enter</button>
      <?php if ($error): ?><p class="error-msg"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    </form>
  </div>

<?php else: ?>
  <div class="topbar">
    <div>
      <h1>&#x1F4F8; Upload Manager</h1>
      <p class="subtitle">Upload images or videos — HEIC is auto-converted in your browser.</p>
    </div>
    <div>
      <a href="index.html" class="view-site">&#x1F517; View Site</a>
      <a href="?logout" class="logout-link">Logout</a>
    </div>
  </div>

  <?php foreach ($messages as [$type, $text]): ?>
    <div class="msg <?= $type ?>"><?= htmlspecialchars($text) ?></div>
  <?php endforeach; ?>

  <form method="POST" enctype="multipart/form-data" id="mainForm">

    <!-- ===== Single Photos ===== -->
    <div class="section-title">&#x1F4F7; Single Photos</div>
    <p class="note" style="margin-bottom:1rem">JPG, PNG, HEIC, WEBP — all saved as JPG.</p>
    <div class="slots-grid">
      <?php
      $photoLabels = ['photo1'=>'Our first memory','photo2'=>'That special day','photo3'=>'Us, always smiling','photo4'=>'Our favorite place'];
      foreach ($photoSlots as $slot):
        $current = currentFile($slot);
      ?>
      <div class="slot-card">
        <?php if ($current): ?>
          <img class="slot-preview" src="media/<?= $current ?>?v=<?= filemtime(MEDIA_DIR.$current) ?>" alt="<?= $slot ?>" />
        <?php else: ?>
          <div class="slot-preview-empty">&#x1F5BC;&#xFE0F;</div>
        <?php endif; ?>
        <div class="slot-info">
          <div class="slot-name"><?= $slot ?> <span style="font-weight:normal;color:#aaa;font-size:.8rem">— <?= $photoLabels[$slot] ?></span></div>
          <div class="slot-current"><?= $current ? $current . ' (' . slotFileSize($slot) . ')' : 'No file yet' ?></div>
          <label class="file-input-label">
            &#x2B06; Choose file
            <input type="file" name="<?= $slot ?>" accept="image/jpeg,image/png,image/heic,image/webp,.heic,.HEIC" onchange="showName(this)" />
          </label>
          <div class="chosen-name" id="name_<?= $slot ?>"></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- ===== Gallery ===== -->
    <div class="section-title">&#x1F3DE;&#xFE0F; Gallery — Unlimited Photos</div>
    <p class="note" style="margin-bottom:1rem">Drag &amp; drop or click to add photos. The site updates automatically. Delete to remove a slot.</p>

    <!-- Drop zone for new gallery images -->
    <label class="gallery-add-zone" id="galleryDropZone">
      <span class="add-icon">&#x2795;</span>
      <p>Click or drag photos here to add to gallery</p>
      <p style="font-size:.75rem;color:#bbb;margin-top:.3rem">JPG, PNG, HEIC, WEBP — multiple files supported</p>
      <input type="file" name="gallery_new[]" id="galleryInput" multiple
             accept="image/jpeg,image/png,image/heic,image/webp,.heic,.HEIC"
             onchange="previewGalleryFiles(this)" />
    </label>

    <!-- Preview of new files before upload -->
    <div class="slots-grid" id="galleryNewPreviews"></div>

    <!-- Existing gallery slots -->
    <?php if (!empty($gallerySlots)): ?>
    <p class="note" style="margin-top:1rem;margin-bottom:.6rem">Existing gallery photos (<?= count($gallerySlots) ?> total):</p>
    <div class="slots-grid">
      <?php foreach ($gallerySlots as $slot):
        $current = currentFile($slot);
      ?>
      <div class="slot-card">
        <?php if ($current): ?>
          <img class="slot-preview" src="media/<?= $current ?>?v=<?= filemtime(MEDIA_DIR.$current) ?>" alt="<?= $slot ?>" />
        <?php else: ?>
          <div class="slot-preview-empty">&#x1F5BC;&#xFE0F;</div>
        <?php endif; ?>
        <div class="slot-info">
          <div class="slot-name"><?= $slot ?></div>
          <div class="slot-current"><?= $current ? slotFileSize($slot) : 'empty' ?></div>
          <!-- Delete button submits its own mini form -->
          <button type="button" class="btn-delete"
                  onclick="deleteSlot('<?= $slot ?>')">&#x1F5D1; Delete</button>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
      <p class="note" style="margin-top:.5rem">No gallery photos yet — add some above.</p>
    <?php endif; ?>

    <!-- ===== Video ===== -->
    <div class="section-title">&#x1F3A5; Video &amp; Thumbnail</div>
    <div class="slots-grid">
      <?php foreach (array_merge($videoSlots, $thumbSlots) as $slot):
        $current = currentFile($slot);
        $isVideo = in_array($slot, $videoSlots);
      ?>
      <div class="slot-card">
        <?php if ($current && $isVideo): ?>
          <video class="slot-preview" src="media/<?= $current ?>" muted></video>
        <?php elseif ($current): ?>
          <img class="slot-preview" src="media/<?= $current ?>?v=<?= filemtime(MEDIA_DIR.$current) ?>" alt="<?= $slot ?>" />
        <?php else: ?>
          <div class="slot-preview-empty"><?= $isVideo ? '&#x1F3A5;' : '&#x1F5BC;&#xFE0F;' ?></div>
        <?php endif; ?>
        <div class="slot-info">
          <div class="slot-name"><?= $slot ?></div>
          <div class="slot-current"><?= $current ? "$current (" . slotFileSize($slot) . ")" : 'No file yet' ?></div>
          <label class="file-input-label">
            &#x2B06; Choose file
            <input type="file" name="<?= $slot ?>"
                   accept="<?= $isVideo ? 'video/mp4,video/webm,.mp4,.webm' : 'image/jpeg,image/png,image/heic,image/webp,.heic' ?>"
                   onchange="showName(this)" />
          </label>
          <div class="chosen-name" id="name_<?= $slot ?>"></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <button type="button" class="btn-upload" id="uploadBtn">&#x2705; Save All Uploads</button>
    <div id="convertStatus"></div>

  </form>

  <!-- Hidden delete form -->
  <form method="POST" id="deleteForm" style="display:none">
    <input type="hidden" name="delete_gallery" id="deleteSlotInput" />
  </form>

<?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/heic2any@0.0.4/dist/heic2any.min.js"></script>
<script>
// ── Show chosen filename ──────────────────────────────────────
function showName(input) {
  const el = document.getElementById('name_' + input.name);
  if (!el || !input.files[0]) return;
  const ext = input.files[0].name.split('.').pop().toLowerCase();
  el.textContent = input.files[0].name + (ext === 'heic' ? ' → will convert' : '');
}

// ── Gallery drop zone ─────────────────────────────────────────
const dropZone   = document.getElementById('galleryDropZone');
const previewBox = document.getElementById('galleryNewPreviews');

if (dropZone) {
  dropZone.addEventListener('dragover',  e => { e.preventDefault(); dropZone.classList.add('drag-over'); });
  dropZone.addEventListener('dragleave', () => dropZone.classList.remove('drag-over'));
  dropZone.addEventListener('drop', e => {
    e.preventDefault();
    dropZone.classList.remove('drag-over');
    const input = document.getElementById('galleryInput');
    const dt = new DataTransfer();
    // merge existing + dropped
    [...(input.files || [])].forEach(f => dt.items.add(f));
    [...e.dataTransfer.files].forEach(f => dt.items.add(f));
    input.files = dt.files;
    previewGalleryFiles(input);
  });
}

function previewGalleryFiles(input) {
  previewBox.innerHTML = '';
  [...input.files].forEach(file => {
    const card = document.createElement('div');
    card.className = 'slot-card';
    const ext = file.name.split('.').pop().toLowerCase();
    const label = document.createElement('div');
    label.className = 'slot-current';
    label.style.padding = '.4rem .8rem 0';
    label.textContent = file.name + (ext === 'heic' ? ' → JPG' : '');

    if (ext === 'heic') {
      const empty = document.createElement('div');
      empty.className = 'slot-preview-empty';
      empty.textContent = '🔄';
      empty.style.fontSize = '2rem';
      card.appendChild(empty);
    } else {
      const img = document.createElement('img');
      img.className = 'slot-preview';
      img.src = URL.createObjectURL(file);
      card.appendChild(img);
    }
    card.appendChild(label);
    previewBox.appendChild(card);
  });
}

// ── Delete gallery slot ───────────────────────────────────────
function deleteSlot(slot) {
  if (!confirm('Delete ' + slot + '? Gallery will be renumbered.')) return;
  document.getElementById('deleteSlotInput').value = slot;
  document.getElementById('deleteForm').submit();
}

// ── Upload — convert HEIC in browser first ────────────────────
document.getElementById('uploadBtn').addEventListener('click', async function() {
  const btn    = this;
  const status = document.getElementById('convertStatus');
  btn.disabled = true;

  // Collect all file inputs
  const inputs = document.querySelectorAll('#mainForm input[type=file]');
  let heicCount = 0;

  for (const input of inputs) {
    if (!input.files.length) continue;
    const isMultiple = input.multiple;

    if (isMultiple) {
      // gallery_new[] — multiple files
      const newDt = new DataTransfer();
      for (const file of input.files) {
        const ext = file.name.split('.').pop().toLowerCase();
        if (ext === 'heic') {
          heicCount++;
          status.textContent = `Converting ${file.name}...`;
          try {
            const blob = await heic2any({ blob: file, toType: 'image/jpeg', quality: 0.88 });
            newDt.items.add(new File([blob], file.name.replace(/\.heic$/i, '.jpg'), { type: 'image/jpeg' }));
          } catch(e) {
            alert('Could not convert ' + file.name + ': ' + e.message);
            btn.disabled = false; status.textContent = ''; return;
          }
        } else {
          newDt.items.add(file);
        }
      }
      input.files = newDt.files;
    } else {
      // single file input
      const file = input.files[0];
      if (!file) continue;
      const ext = file.name.split('.').pop().toLowerCase();
      if (ext === 'heic') {
        heicCount++;
        status.textContent = `Converting ${file.name}...`;
        try {
          const blob = await heic2any({ blob: file, toType: 'image/jpeg', quality: 0.88 });
          const newDt = new DataTransfer();
          newDt.items.add(new File([blob], input.name + '.jpg', { type: 'image/jpeg' }));
          input.files = newDt.files;
        } catch(e) {
          alert('Could not convert ' + file.name + ': ' + e.message);
          btn.disabled = false; status.textContent = ''; return;
        }
      }
    }
  }

  status.textContent = heicCount ? `${heicCount} file(s) converted. Uploading...` : 'Uploading...';
  document.getElementById('mainForm').submit();
});
</script>
</body>
</html>
