        </main>
    </div>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>?v=<?= (int) (@filemtime(APP_ROOT . '/assets/js/app.js') ?: 1) ?>"></script>
<?php if (!empty($extraScripts)): ?>
    <?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
