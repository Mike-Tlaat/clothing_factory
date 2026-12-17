<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$client_id = intval($_GET['client_id'] ?? 0);
$error = null;

try {
    if ($client_id <= 0) {
        throw new Exception('بيانات غير مكتملة.');
    }

    $stmt = $db->prepare("SELECT id, name, phone FROM special_clients WHERE id = ?");
    $stmt->execute([$client_id]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$client) {
        throw new Exception('العميل غير مسجل.');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_client'])) {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if ($name) {
            $stmt = $db->prepare("UPDATE special_clients SET name = ?, phone = ? WHERE id = ?");
            $stmt->execute([$name, $phone, $client_id]);
            header('Location: sold_products_private_index.php');
            exit;
        }
        $error = 'يرجى إدخال اسم عميل صالح.';
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_client_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<main class="settings-container sold-products-private-client-edit-page">
    <?php if ($error): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <p><?php echo htmlspecialchars($error); ?></p>
        </div>
        <div>
            <a href="sold_products_private_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع للعملاء الخاصين
            </a>
        </div>
    <?php else: ?>
        <header class="page-header">
            <div class="page-header-content">
                <h1>
                    <i class="fas fa-user-edit text-primary"></i> 
                    تعديل بيانات العميل: <?php echo htmlspecialchars($client['name']); ?>
                </h1>
                <p class="subtitle">تعديل الاسم أو رقم الهاتف للعميل الخاص</p>
            </div>
            <div class="page-actions">
                <a href="sold_products_private_index.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-right"></i> رجوع لقائمة العملاء
                </a>
            </div>
        </header>

        <section class="card mb-4">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
                <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-id-card text-primary"></i> البيانات الشخصية
                </h2>
            </div>

            <form method="POST" class="form-grid">
                <div class="form-group">
                    <label for="name"><i class="fas fa-user"></i> اسم العميل <span class="text-danger">*</span></label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($client['name']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="phone"><i class="fas fa-phone"></i> رقم الهاتف</label>
                    <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($client['phone'] ?? ''); ?>" placeholder="01xxxxxxxxx">
                </div>

                <div class="form-actions full-width" style="margin-top: 10px; display: flex; gap: 10px;">
                    <button type="submit" name="update_client" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ التعديلات
                    </button>
                    <a href="sold_products_private_index.php" class="btn btn-secondary">
                        إلغاء
                    </a>
                </div>
            </form>
        </section>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
