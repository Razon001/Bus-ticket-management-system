<footer class="footer no-print">
  <div class="container flex between">
    <div>&copy; <?= date('Y') ?> <?= e(setting('site_name', 'BusGo')) ?> — intercity bus tickets, made simple.</div>
    <div>
      Hotline: <?= e(setting('support_phone', '')) ?> ·
      <a href="mailto:<?= e(setting('support_email', '')) ?>"><?= e(setting('support_email', '')) ?></a>
    </div>
  </div>
</footer>
</body>
</html>
