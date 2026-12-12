(function () {
    var cfg = window.PWA_DOGUM_GUNU;
    if (!cfg || !cfg.aktif) return;

    var key = 'pwa_dogum_gunu_' + (cfg.hesap || window.PWA_ACCOUNT_KEY || '') + '_' + cfg.tarih;
    try {
        if (localStorage.getItem(key)) return;
        localStorage.setItem(key, '1');
    } catch (e) { }

    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var canvas = document.createElement('canvas');
    canvas.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:99999';
    var ctx = canvas.getContext('2d');
    var dpr = window.devicePixelRatio || 1;
    var W = 0, H = 0;

    function resize() {
        W = window.innerWidth; H = window.innerHeight;
        canvas.width = W * dpr; canvas.height = H * dpr;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }

    var colors = ['#f43f5e', '#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899', '#facc15'];
    var parts = [];

    function burst(x, y, count, spread, power) {
        for (var i = 0; i < count; i++) {
            var a = -Math.PI / 2 + (Math.random() - 0.5) * spread;
            var v = power * (0.5 + Math.random() * 0.7);
            parts.push({
                x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v,
                w: 6 + Math.random() * 6, h: 4 + Math.random() * 5,
                r: Math.random() * 6.28, vr: (Math.random() - 0.5) * 0.4,
                c: colors[(Math.random() * colors.length) | 0], life: 0
            });
        }
    }

    function banner() {
        var el = document.createElement('div');
        el.style.cssText = 'position:fixed;left:50%;top:18%;transform:translate(-50%,-20px) scale(.9);opacity:0;z-index:100000;'
            + 'background:#fff;border-radius:20px;padding:18px 24px;text-align:center;box-shadow:0 10px 40px rgba(0,0,0,.25);'
            + 'transition:all .45s cubic-bezier(.2,1.4,.4,1);max-width:86vw;pointer-events:none;font-family:inherit';
        var ad = document.createElement('div');
        ad.style.cssText = 'font-size:15px;color:#475569;margin-top:4px';
        ad.textContent = cfg.ad || '';
        var t = document.createElement('div');
        t.style.cssText = 'font-size:20px;font-weight:700;color:#1e293b';
        t.textContent = '🎂 Doğum Günün Kutlu Olsun!';
        el.appendChild(t); el.appendChild(ad);
        document.body.appendChild(el);
        requestAnimationFrame(function () {
            el.style.opacity = '1'; el.style.transform = 'translate(-50%,0) scale(1)';
        });
        setTimeout(function () {
            el.style.opacity = '0'; el.style.transform = 'translate(-50%,-20px) scale(.9)';
            setTimeout(function () { el.remove(); }, 500);
        }, 4500);
    }

    function start() {
        document.body.appendChild(canvas);
        resize();
        window.addEventListener('resize', resize);
        banner();
        if (reduce) { setTimeout(function () { canvas.remove(); }, 4000); return; }

        burst(W * 0.15, H * 0.85, 90, 1.2, 17);
        burst(W * 0.85, H * 0.85, 90, 1.2, 17);
        setTimeout(function () { burst(W * 0.5, H * 0.7, 120, 2.4, 15); }, 500);
        setTimeout(function () { burst(W * 0.3, H * 0.8, 70, 1.6, 15); burst(W * 0.7, H * 0.8, 70, 1.6, 15); }, 1100);

        var last = performance.now();
        (function frame(now) {
            var dt = Math.min((now - last) / 16.67, 3); last = now;
            ctx.clearRect(0, 0, W, H);
            for (var i = parts.length - 1; i >= 0; i--) {
                var p = parts[i];
                p.vy += 0.35 * dt; p.vx *= 0.99; p.vy *= 0.99;
                p.x += p.vx * dt; p.y += p.vy * dt; p.r += p.vr * dt; p.life += dt;
                if (p.y > H + 20 || p.life > 260) { parts.splice(i, 1); continue; }
                ctx.save();
                ctx.translate(p.x, p.y); ctx.rotate(p.r);
                ctx.globalAlpha = Math.max(0, 1 - p.life / 260);
                ctx.fillStyle = p.c;
                ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
                ctx.restore();
            }
            if (parts.length || now - last < 1800) requestAnimationFrame(frame);
            else { canvas.remove(); window.removeEventListener('resize', resize); }
        })(last);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else setTimeout(start, 400);
})();
