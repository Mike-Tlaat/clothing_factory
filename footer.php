<?php
require_once __DIR__ . '/config.php';
$factory_name = getFactoryName();

$is_spa_partial = (isset($_GET['spa']) && $_GET['spa'] === '1') || (isset($_SERVER['HTTP_X_SPA_REQUEST']) && $_SERVER['HTTP_X_SPA_REQUEST'] === '1');

if ($is_spa_partial) {
	echo '</div>';
	return;
}
?>

	</div>

	<?php
	$script_base = defined('ASSET_BASE') ? ASSET_BASE : '';
	$server_success = null;
	if (!empty($_SESSION['success'])) {
		$server_success = $_SESSION['success'];
		unset($_SESSION['success']);
	} elseif (!empty($_SESSION['message'])) {
		$server_success = $_SESSION['message'];
		unset($_SESSION['message']);
	}
	if ($server_success):
	?>
	<script>
		window.__SERVER_SUCCESS_MESSAGE__ = <?php echo json_encode($server_success, JSON_UNESCAPED_UNICODE); ?>;
	</script>
	<?php endif; ?>
	<script src="<?php echo $script_base; ?>assets/js/core/theme.js?v=<?php echo time(); ?>"></script>
	<script src="<?php echo $script_base; ?>assets/js/core/app.js?v=<?php echo time(); ?>"></script>
	<script src="<?php echo $script_base; ?>assets/js/core/print-system.js?v=<?php echo time(); ?>"></script>
	<script src="<?php echo $script_base; ?>assets/js/core/help-data.js?v=<?php echo time(); ?>"></script>
	<script src="<?php echo $script_base; ?>assets/js/core/help-system.js?v=<?php echo time(); ?>"></script>
</body>
</html>
