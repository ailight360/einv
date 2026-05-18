<?php
// includes/footer.php  –  Called at the bottom of every page
function include_layout_footer(): void {
    // Compute relative path back to app root for asset loading
    $scriptFs  = rtrim(str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME']), '/');
    $appRootFs = rtrim(str_replace('\\', '/', APP_ROOT), '/');
    $scriptDir = dirname($scriptFs);
    $relDepth  = 0;
    $tmp = $scriptDir;
    while (strlen($tmp) > strlen($appRootFs) && $relDepth < 10) {
        $tmp = dirname($tmp);
        $relDepth++;
    }
    $assetBase = str_repeat('../', $relDepth);
?>
  </div><!-- .page-content -->
</div><!-- .main-wrap -->
</div><!-- .erp-shell -->

<!-- ── Toast container ────────────────────────────────── -->
<div id="toastContainer" class="toast-container" aria-live="polite"></div>

<!-- ── Confirm Modal ──────────────────────────────────── -->
<div id="confirmModal" class="modal-backdrop" style="display:none">
  <div class="modal-box">
    <div class="modal-icon modal-icon--danger">
      <svg viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.8">
        <circle cx="12" cy="12" r="10"/>
        <line x1="12" y1="8" x2="12" y2="12"/>
        <line x1="12" y1="16" x2="12.01" y2="16"/>
      </svg>
    </div>
    <h3 id="confirmTitle">Confirm Action</h3>
    <p id="confirmMessage">Are you sure? This cannot be undone.</p>
    <div class="modal-actions">
      <button class="btn btn-ghost" id="confirmCancel">Cancel</button>
      <button class="btn btn-danger" id="confirmOk">Delete</button>
    </div>
  </div>
</div>

<script src="<?= $assetBase ?>assets/js/app.js"></script>
</body>
</html>
<?php
}
