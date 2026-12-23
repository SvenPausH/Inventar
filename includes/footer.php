    </div><!-- /.container -->
</main>

<!-- Admin Modus Modal -->
<div class="modal-overlay" id="adminModal" style="display:none">
    <div class="modal">
        <div class="modal-header">
            <h3>⚙ Admin-Modus aktivieren</h3>
            <button class="modal-close" onclick="closeModal('adminModal')">×</button>
        </div>
        <form method="post" action="<?= BASE_URL ?>/index.php">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="admin_on">
            <div class="modal-body">
                <div class="form-group">
                    <label>Passwort</label>
                    <input type="password" name="admin_pass" class="form-control" autofocus required>
                </div>
                <p class="text-muted small">Im Admin-Modus kann das Buchungsdatum manuell gesetzt werden.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('adminModal')">Abbrechen</button>
                <button type="submit" class="btn btn-warning">Aktivieren</button>
            </div>
        </form>
    </div>
</div>

<footer class="app-footer">
    <span><?= APP_NAME ?> v<?= APP_VERSION ?></span>
    <?php if (isUserAdmin()): ?>
    <span>·</span>
    <a href="<?= BASE_URL ?>/install.php" class="footer-link">Setup</a>
    <?php endif; ?>
</footer>

<script src="<?= BASE_URL ?>/assets/app.js?v=<?= @filemtime(__DIR__ . '/../assets/app.js') ?>"></script>
</body>
</html>
