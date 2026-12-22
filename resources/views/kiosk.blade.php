<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Asakai Flame Laminate</title>
  <style>
    html, body { margin: 0; height: 100%; overflow: hidden; }
    iframe { position: fixed; top: 0; left: 0; border: 0; transform-origin: 0 0; }
  </style>
</head>
<body>
  <iframe id="app" src="{{ route('dashboard') }}?kiosk_version={{ now()->format('Uu') }}" allow="fullscreen" title="Asakai Flame Laminate dashboard"></iframe>
  <script>
    var frame = document.getElementById('app');
    function fit() {
      var w = window.innerWidth, h = window.innerHeight;
      var scale = w > h ? Math.min(1, w / 1600) : 1;
      frame.style.width = (w / scale) + 'px';
      frame.style.height = (h / scale) + 'px';
      frame.style.transform = 'scale(' + scale + ')';
    }
    window.addEventListener('resize', fit);
    document.addEventListener('fullscreenchange', fit);
    fit();
  </script>
</body>
</html>
