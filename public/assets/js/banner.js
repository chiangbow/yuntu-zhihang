// 首页轮播：点击页码切换，自动轮播
(function () {
  var box = document.getElementById('banner');
  if (!box) return;
  var slides = box.querySelectorAll('.slide');
  var pager = box.querySelectorAll('.pager span');
  if (slides.length <= 1) return;
  var cur = 0;
  function show(i) {
    cur = (i + slides.length) % slides.length;
    slides.forEach(function (s, k) { s.classList.toggle('on', k === cur); });
    pager.forEach(function (p, k) { p.classList.toggle('on', k === cur); });
  }
  pager.forEach(function (p) {
    p.addEventListener('click', function () { show(parseInt(p.dataset.i, 10)); });
  });
  setInterval(function () { show(cur + 1); }, 5000);
})();
