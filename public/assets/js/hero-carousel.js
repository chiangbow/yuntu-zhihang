// 前台轻量轮播：原生 JS，多种出入效果随机轮换（WAAPI 关键帧动画）
// 容器 data-effect：
//   fade   仅交叉淡入
//   shrink 仅缩放淡出
//   slide  横滑轨道
//   mix    随机轮换下列效果（默认）
// 内置可轮换效果：fade / shrink / slide-left / slide-up / zoom-in
(function () {
  // 每种效果：next 图入场首帧状态（终态统一为 opacity:1; transform:none）
  var EFFECTS = {
    'fade':       { opacity: 0,  transform: 'none' },
    'shrink':     { opacity: 0,  transform: 'scale(1.08)' },
    'slide-left': { opacity: 1,  transform: 'translateX(100%)' },
    'slide-up':   { opacity: 1,  transform: 'translateY(100%)' },
    'zoom-in':    { opacity: 0,  transform: 'scale(1.15)' }
  };
  var MIX_POOL = ['fade', 'shrink', 'slide-left', 'slide-up', 'zoom-in'];
  var DURATION = 800;

  function initCarousel(car) {
    var slides = Array.prototype.slice.call(car.querySelectorAll('.ks-slide'));
    if (!slides.length) return;

    var effect = (car.getAttribute('data-effect') || 'mix').toLowerCase();
    var dots = [];
    var dotBox = car.querySelector('.ks-dots');
    var cur = 0, timer = null, track = null;
    var lastEff = null;

    if (slides.length === 1) {
      slides[0].classList.add('on');
      return;
    }
    slides[0].classList.add('on');

    // slide 模式：横向轨道，轨道总宽 = 张数 × 100%，每张 = 容器一屏宽
    if (effect === 'slide') {
      track = document.createElement('div');
      track.className = 'ks-track';
      slides.forEach(function (s) { track.appendChild(s); });
      car.insertBefore(track, dotBox || null);
      var n = slides.length, w = 100 / n;
      track.style.width = (n * 100) + '%';
      slides.forEach(function (s) { s.style.width = w + '%'; });
      track.style.transform = 'translateX(0)';
    }

    if (dotBox) {
      slides.forEach(function (_, i) {
        var d = document.createElement('span');
        if (i === 0) d.className = 'on';
        d.addEventListener('click', function () { go(i); restart(); });
        dotBox.appendChild(d);
        dots.push(d);
      });
    }

    function pickEffect() {
      if (effect === 'fade' || effect === 'shrink') return effect;
      if (EFFECTS[effect]) return effect;
      // 排除上一次用过的效果，保证相邻两次切换不重复
      var pool = MIX_POOL.filter(function (e) { return e !== lastEff; });
      var eff = pool[Math.floor(Math.random() * pool.length)];
      lastEff = eff;
      return eff;
    }

    function clearAnim(s) {
      if (s._anim) { s._anim.cancel(); s._anim = null; }
      if (s.getAnimations) { s.getAnimations().forEach(function (a) { a.cancel(); }); }
    }

    function resetSlide(s) {
      s.classList.remove('on');
      clearAnim(s);
      s.style.opacity = '';
      s.style.transform = '';
    }

    function playEnter(next, st) {
      clearAnim(next);
      next.style.opacity = '';
      next.style.transform = '';
      var anim = next.animate(
        [
          { opacity: st.opacity, transform: st.transform },
          { opacity: 1, transform: 'none' }
        ],
        { duration: DURATION, easing: 'cubic-bezier(.22,.61,.36,1)', fill: 'forwards' }
      );
      anim.onfinish = function () {
        next.style.opacity = '1';
        next.style.transform = 'none';
        next._anim = null;
      };
      next._anim = anim;
    }

    function go(i) {
      var prev = cur;
      cur = (i + slides.length) % slides.length;

      if (effect === 'slide') {
        track.style.transform = 'translateX(' + (-cur * (100 / slides.length)) + '%)';
      } else {
        var eff = pickEffect();
        var next = slides[cur];
        var st = EFFECTS[eff] || EFFECTS['fade'];

        resetSlide(slides[prev]);
        next.classList.add('on');
        playEnter(next, st);
      }

      if (dots[prev]) dots[prev].classList.remove('on');
      if (dots[cur]) dots[cur].classList.add('on');
    }

    function next() { go(cur + 1); }
    function stop() { if (timer) { clearInterval(timer); timer = null; } }
    function start() { stop(); timer = setInterval(next, 3500); }
    function restart() { start(); }

    // 不做悬停暂停：保持轮播始终自动循环
    start();
  }

  function boot() {
    var all = document.querySelectorAll('.ks-carousel');
    for (var i = 0; i < all.length; i++) initCarousel(all[i]);
  }
  if (document.readyState !== 'loading') boot();
  else document.addEventListener('DOMContentLoaded', boot);
})();
