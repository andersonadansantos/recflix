(function () {
  var links = document.querySelectorAll('link[rel~="icon"][type="image/png"]');
  if (!links.length) return;
  var frames = [];
  links.forEach(function (link) {
    var href = link.getAttribute('href');
    if (!href || href.indexOf('favicon-') === -1) return;
    var off = href.replace(/favicon-(\d+)\.png/, 'favicon-$1-off.png');
    if (off === href) return;
    frames.push({ link: link, on: href, off: off });
  });
  if (!frames.length) return;
  var visible = true;
  setInterval(function () {
    visible = !visible;
    frames.forEach(function (f) {
      if (f.link.getAttribute('href') !== (visible ? f.on : f.off)) {
        f.link.setAttribute('href', visible ? f.on : f.off);
      }
    });
  }, 550);
})();
