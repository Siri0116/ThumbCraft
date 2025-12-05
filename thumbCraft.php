<?php
// ThumbCraft — Full page with card layout + HTML preview + modal gallery

function extractYoutubeID($url) {
    $url = trim($url);
    if ($url === '') return false;
    $pattern = '%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=)|youtu\.be/)([^"&?/ ]{11})%i';
    if (preg_match($pattern, $url, $matches)) return $matches[1];
    $parts = @parse_url($url);
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $qs);
        if (!empty($qs['v']) && strlen($qs['v']) === 11) return $qs['v'];
    }
    return false;
}

function h($s) { return htmlspecialchars($s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }

$inputText = '';
$error = '';
$videos = [];
$sizes = ['maxresdefault'=>'maxresdefault.jpg','hqdefault'=>'hqdefault.jpg','sddefault'=>'sddefault.jpg'];
$selectedSize = 'maxresdefault';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $inputText = trim($_POST['links'] ?? '');
    $selectedSize = $_POST['size'] ?? 'maxresdefault';
    if ($inputText === '') {
        $error = 'Please paste one or more YouTube URLs (one per line).';
    } else {
        $lines = preg_split("/\r\n|\n|\r/", $inputText);
        $seen = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $id = extractYoutubeID($line);
            if ($id && !isset($seen[$id])) {
                $seen[$id] = true;
                $thumbs = [];
                foreach ($sizes as $key => $file) {
                    $thumbs[$key] = "https://img.youtube.com/vi/{$id}/{$file}";
                }
                $videos[] = ['id'=>$id,'original'=>$line,'thumbs'=>$thumbs];
            }
        }
        if (empty($videos)) $error = 'No valid YouTube links were found.';
    }
}

// Generate full HTML for copy/download
$exportHtml = '';
if (!empty($videos)) {
    $cardsHtml = '';
    foreach ($videos as $v) {
        $id = $v['id'];
        $thumbUrl = $v['thumbs'][$selectedSize] ?? $v['thumbs']['maxresdefault'];
        $cardsHtml .= <<<HTML
<div class="card">
  <div class="thumb" data-video-id="{$id}" role="button" tabindex="0">
    <img src="{$thumbUrl}" alt="YouTube thumbnail">
    <div class="play">
      <svg width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
        <circle cx="12" cy="12" r="12" fill="#000" opacity="0.6"/>
        <path d="M10 8l6 4-6 4V8z" fill="#fff"/>
      </svg>
    </div>
  </div>
</div>
HTML;
    }

    $exportHtml = <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Video Gallery</title>
<style>
  :root{--bg:whitesmoke;--card:#fff;--muted:#6b6b6b;--accent:#66B032}
  html,body{height:100%;margin:0;font-family:Inter,system-ui,Segoe UI,Roboto,Arial;background:var(--bg);color:#222}
  .wrap{max-width:1100px;margin:40px auto;padding:20px}
  .gallery{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;align-items:start}
  @media(max-width:980px){.gallery{grid-template-columns:repeat(2,1fr)}}
  @media(max-width:620px){.gallery{grid-template-columns:1fr}}
  .card{background:var(--card);border-radius:12px;overflow:hidden;box-shadow:0 8px 26px rgba(0,0,0,0.08);padding:0}
  .thumb{position:relative;cursor:pointer;display:block;overflow:hidden}
  .thumb img{width:100%;height:220px;object-fit:cover;display:block;transition:transform .35s ease}
  .thumb:hover img{transform:scale(1.03)}
  .play{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none}
  .modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,0.6);display:none;align-items:center;justify-content:center;z-index:9999;padding:20px}
  .modal{width:100%;max-width:980px;background:#000;border-radius:12px;overflow:hidden;box-shadow:0 12px 40px rgba(0,0,0,0.5)}
  .modal iframe{width:100%;height:560px;border:0;display:block}
  .modal .close{position:absolute;right:8px;top:8px;background:rgba(255,255,255,0.12);border-radius:8px;padding:6px;cursor:pointer;z-index:2}
  @media(max-width:800px){.modal iframe{height:320px}}
  .header{display:flex;align-items:center;justify-content:space-between;margin-bottom:18px}
  .center{text-align:center}
</style>
</head>
<body>
  <div class="wrap">
    <div class="center header" style = 'background:  black;'>
      <h2 style="margin:0">Video Gallery</h2>
      <div style="color:var(--muted);font-size:14px">Play videos in-modal without redirecting to YouTube</div>
    </div>
    <div class="gallery">
      {$cardsHtml}
    </div>
  </div>

  <div class="modal-backdrop" id="backdrop" aria-hidden="true">
    <div class="modal" role="dialog" aria-modal="true">
      <button class="close" id="closeBtn" aria-label="Close">✕</button>
      <iframe id="player" src="" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
    </div>
  </div>

<script>
(function(){
  const backdrop = document.getElementById('backdrop');
  const player = document.getElementById('player');
  const closeBtn = document.getElementById('closeBtn');

  function openModal(id){
    player.src = `https://www.youtube.com/embed/${id}?autoplay=1&rel=0&modestbranding=1`;
    backdrop.style.display = 'flex';
    backdrop.setAttribute('aria-hidden','false');
    document.body.style.overflow = 'hidden';
  }
  function closeModal(){
    player.src = '';
    backdrop.style.display = 'none';
    backdrop.setAttribute('aria-hidden','true');
    document.body.style.overflow = '';
  }

  document.querySelectorAll('.thumb').forEach(el=>{
    el.addEventListener('click', ()=> {
      const id = el.getAttribute('data-video-id');
      if (id) openModal(id);
    });
    el.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        const id = el.getAttribute('data-video-id');
        if (id) openModal(id);
      }
    });
  });

  closeBtn.addEventListener('click', closeModal);
  backdrop.addEventListener('click', function(e){ if (e.target === backdrop) closeModal(); });
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeModal(); });
})();
</script>
</body>
</html>
HTML;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>ThumbCraft — Multi Convert (Cards)</title>
<style>
:root{
    --bg:whitesmoke; --card:#fff; --accent:#FF7F50; --accent2:#FFB07A; --muted:#6b6b6b;
}
html,body{height:100%;margin:0;background:var(--bg);font-family:Inter,system-ui,Segoe UI,Roboto,Arial;color:#222;}
.wrap{max-width:1100px;margin:28px auto;padding:18px; display:flex; flex-direction:column; gap:24px;}
header{
    margin-bottom:0; 
    background: linear-gradient(135deg,var(--accent),var(--accent2)); 
    color:#fff; 
    text-align:center;
    border-radius:18px;
    padding:24px;
    box-shadow:0 12px 28px rgba(0,0,0,0.1);
}
header h1{margin:0;font-size:26px;}
header p{margin:6px 0 0;font-size:14px;}
.panel, .results-section, footer{
    border-radius:18px;
    background:var(--card);
    box-shadow:0 10px 30px rgba(0,0,0,0.06);
    padding:20px;
}
.panel form .row{display:flex;gap:12px;align-items:flex-start;flex-wrap:wrap;}
textarea[name="links"]{flex:1;min-height:160px;border-radius:14px;border:1px solid #e6e6e6;padding:12px;font-size:14px;resize:vertical;}
.sizes{display:flex;gap:8px;align-items:center;margin-bottom:12px;}
.sizes label{font-size:13px;color:var(--muted);cursor:pointer;}
.btn{padding:12px 18px;border-radius:24px;border:0;background:linear-gradient(135deg,var(--accent),var(--accent2));color:#fff;cursor:pointer;font-weight:600;}
.btn:hover{filter:brightness(1.1);}
.hint{margin-top:10px;color:var(--muted);font-size:13px;}
.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;margin-top:18px;}
@media(max-width:980px){.grid{grid-template-columns:repeat(2,1fr);}}
@media(max-width:620px){.grid{grid-template-columns:1fr;}}
.thumb-card{border-radius:14px;overflow:hidden;box-shadow:0 8px 22px rgba(0,0,0,0.06);text-align:center;position:relative;transition:0.3s;padding:12px;background:#fff;}
.thumb-card:hover{transform:translateY(-4px);box-shadow:0 12px 28px rgba(0,0,0,0.1);}
.thumb-card iframe{width:100%;height:200px;border-radius:12px;}
.card-title{font-weight:600;font-size:14px;margin:10px 0 6px;}
.code-box{margin-top:10px;}
textarea.code{width:100%;min-height:120px;border-radius:14px;border:1px solid #e6e6e6;padding:10px;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,"Roboto Mono",monospace;font-size:13px;resize:vertical;}
.small{font-size:13px;color:var(--muted);}
.actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:10px;justify-content:flex-start;}
footer{text-align:center;color:#fff;background: linear-gradient(135deg,var(--accent2),var(--accent));}
</style>
</head>
<body>
<div class="wrap">
<header>
<h1>ThumbCraft — Multi Convert</h1>
<p>Paste multiple YouTube links. Each video is shown as a card with embed code.</p>
</header>

<div class="panel">
<form method="post" novalidate>
  <div class="row">
    <textarea name="links" placeholder="Paste YouTube links here — one per line"><?= h($inputText) ?></textarea>
    <div style="min-width:220px;display:flex;flex-direction:column;gap:12px;">
      <div class="sizes">
        <label><input type="radio" name="size" value="maxresdefault" <?= $selectedSize==='maxresdefault' ? 'checked' : '' ?>> Max</label>
        <label><input type="radio" name="size" value="hqdefault" <?= $selectedSize==='hqdefault' ? 'checked' : '' ?>> HQ</label>
        <label><input type="radio" name="size" value="sddefault" <?= $selectedSize==='sddefault' ? 'checked' : '' ?>> SD</label>
      </div>
      <button type="submit" class="btn">Convert</button>
      <div class="hint small">Tip: Use YouTube links (full or short). Duplicates removed automatically.</div>
    </div>
  </div>
</form>
<?php if($error): ?><div style="margin-top:12px;color:#b00020;font-weight:600"><?= h($error) ?></div><?php endif; ?>
</div>

<?php if(!empty($videos)): ?>
<div class="results-section">
  <div class="grid">
    <?php foreach($videos as $v):
      $id = $v['id'];
      $embed = "<iframe src='https://www.youtube.com/embed/{$id}' frameborder='0' allowfullscreen></iframe>";
    ?>
    <div class="thumb-card">
      <div class="card-title">Video ID: <?= h($id) ?></div>
      <?= $embed ?>

    </div>
    <?php endforeach; ?>
  </div>

  <div class="code-box">
    <label class="small">Full page HTML (copy or download)</label>
    <textarea id="codeArea" class="code" readonly><?= h($exportHtml) ?></textarea>
    <div class="actions">
      <button class="btn" id="copyBtn">Copy Full HTML</button>
      <button class="btn" id="downloadBtn">Download HTML</button>
    </div>
  </div>
</div>
<?php endif; ?>

<footer>
Made with ♥ — ThumbCraft | Cards + Embed HTML
</footer>
</div>

<script>
// Copy & download functionality
(function(){
  const copyBtn=document.getElementById('copyBtn');
  const downloadBtn=document.getElementById('downloadBtn');
  const codeArea=document.getElementById('codeArea');
  if(copyBtn && codeArea){
    copyBtn.addEventListener('click',function(){
      codeArea.select();
      codeArea.setSelectionRange(0,999999);
      try{
        const ok=document.execCommand('copy');
        if(ok){copyBtn.textContent='Copied ✓'; setTimeout(()=>copyBtn.textContent='Copy Full HTML',1600);}
        else{alert('Copy failed — select and copy manually.');}
      }catch(e){alert('Copy not supported — select and copy manually.');}
    });
  }
  if(downloadBtn && codeArea){
    downloadBtn.addEventListener('click',function(){
      const blob=new Blob([codeArea.value],{type:'text/html'});
      const url=URL.createObjectURL(blob);
      const a=document.createElement('a'); a.href=url; a.download='thumbcraft-gallery.html';
      document.body.appendChild(a); a.click();
      setTimeout(()=>{URL.revokeObjectURL(url); a.remove();},1000);
    });
  }
})();
</script>
</body>
</html>
