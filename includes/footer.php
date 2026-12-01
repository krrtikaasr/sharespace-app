    </main>
</div>

<!-- ===== Navbar bawah (HP): disamakan dengan sidebar Jelajahi ===== -->
<nav class="lg:hidden fixed bottom-0 inset-x-0 z-30 bg-white border-t border-slate-100 px-3 pt-2 flex items-center justify-around" style="padding-bottom: calc(0.5rem + env(safe-area-inset-bottom))">
    <?php foreach ($menuSidebar as $kunciMenu => [$labelMenu, $hrefMenu, $ikonMenu]): $aktifMenu = ($kunciMenu === $navAktif); ?>
        <a href="<?= e($hrefMenu) ?>" class="flex flex-col items-center gap-1 py-1 px-2 <?= $aktifMenu ? 'text-[#2554E8]' : 'text-slate-400' ?>">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="<?= $aktifMenu ? '2' : '1.8' ?>" viewBox="0 0 24 24"><?= $ikonMenu ?></svg>
            <span class="text-[10px] <?= $aktifMenu ? 'font-semibold' : 'font-medium' ?>"><?= e($labelMenu) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<script>
(function () {
    // Panel notifikasi
    var btn = document.getElementById('btnNotif'), pnl = document.getElementById('panelNotif');
    if (btn && pnl) {
        btn.addEventListener('click', function (e) { e.stopPropagation(); pnl.classList.toggle('hidden'); });
        document.addEventListener('click', function (e) { if (!pnl.contains(e.target)) pnl.classList.add('hidden'); });
    }

    // Tandai semua notifikasi dibaca
    var baca = document.getElementById('btnBacaSemua');
    if (baca) {
        baca.addEventListener('click', function () {
            fetch('<?= e($BASE) ?>aksi-notifikasi.php', { method: 'POST', body: new URLSearchParams({ csrf: '<?= csrf_token() ?>' }) }).catch(function () {});
            document.querySelectorAll('[data-notif-dot]').forEach(function (el) { el.remove(); });
            var d = document.getElementById('dotNotif'); if (d) d.remove();
        });
    }

    // Service worker (PWA)
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('<?= e($BASE) ?>sw.js').catch(function () {});
        });
    }
})();
</script>
<?php if (!empty($skripHalaman)) echo $skripHalaman; ?>
</body>
</html>