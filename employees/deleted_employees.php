<?php
   require_once __DIR__ . '/../header.php';
   require_once __DIR__ . '/../config.php';

   $errors = [];
   $success = '';

   if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_id'])) {
       try {
           $employee_id = $_POST['restore_id'];
           // استرجاع العامل
           $stmt = $db->prepare("UPDATE employees SET is_deleted = FALSE WHERE id = ?");
           $stmt->execute([$employee_id]);
           // حذف العامل من جدول deleted_employees
           $stmt = $db->prepare("DELETE FROM deleted_employees WHERE id = ?");
           $stmt->execute([$employee_id]);
           $success = "تم استرجاع العامل بنجاح.";
       } catch (PDOException $e) {
           file_put_contents(__DIR__ . '/../debug.log', "خطأ في استرجاع العامل: " . $e->getMessage() . "\n", FILE_APPEND);
           $errors[] = "خطأ أثناء الاسترجاع: " . $e->getMessage();
       }
   }

   if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['permanent_delete_id'])) {
       try {
           $employee_id = $_POST['permanent_delete_id'];
           // حذف العامل نهائيًا من جدول employees
           $stmt = $db->prepare("DELETE FROM employees WHERE id = ?");
           $stmt->execute([$employee_id]);
           // حذف العامل من جدول deleted_employees
           $stmt = $db->prepare("DELETE FROM deleted_employees WHERE id = ?");
           $stmt->execute([$employee_id]);
           $success = "تم حذف العامل نهائيًا.";
       } catch (PDOException $e) {
           file_put_contents(__DIR__ . '/../debug.log', "خطأ في الحذف النهائي: " . $e->getMessage() . "\n", FILE_APPEND);
           $errors[] = "خطأ أثناء الحذف النهائي: " . $e->getMessage();
       }
   }

   try {
       $deleted_employees = $db->query("SELECT * FROM deleted_employees ORDER BY deleted_at DESC")->fetchAll(PDO::FETCH_ASSOC);
   } catch (PDOException $e) {
       file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات العمال المحذوفين: " . $e->getMessage() . "\n", FILE_APPEND);
       $errors[] = "خطأ في جلب بيانات العمال المحذوفين.";
   }
   ?>

<main class="settings-container">
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-user-slash"></i> أرشيف العمال المحذوفين</h1>
            <p class="page-subtitle">سجل العاملين المحذوفين مؤقتاً، مع إمكانية الاسترجاع أو الحذف النهائي من النظام.</p>
        </div>
        <div class="top-actions">
            <a href="employees_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>رجوع لإدارة العاملين</span>
            </a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-circle"></i>
            <div>
                <?php foreach ($errors as $error): ?>
                    <div><?php echo htmlspecialchars($error); ?></div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success mb-4">
            <i class="fas fa-check-circle"></i>
            <div><?php echo htmlspecialchars($success); ?></div>
        </div>
    <?php endif; ?>

    <!-- Summary Stat -->
    <div class="stats-grid mb-5">
        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-user-times"></i>
            </div>
            <div class="info">
                <p>إجمالي العمال في سلة المحذوفات</p>
                <h3><?php echo count($deleted_employees); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">عامل</span></h3>
            </div>
        </div>
    </div>

    <!-- Deleted Employees Table Card -->
    <div class="card table-card" style="padding: 0; overflow: hidden;">
        <div class="table-wrap">
            <table class="table-striped">
                <thead>
                    <tr>
                        <th style="width: 90px;"><i class="fas fa-id-badge"></i> ID</th>
                        <th><i class="fas fa-user"></i> اسم العامل</th>
                        <th><i class="fas fa-briefcase"></i> المسمى الوظيفي</th>
                        <th><i class="fas fa-phone"></i> رقم الهاتف</th>
                        <th><i class="fas fa-calendar-times"></i> تاريخ الحذف</th>
                        <th style="width: 180px;"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($deleted_employees)): ?>
                        <?php foreach ($deleted_employees as $employee): ?>
                        <tr>
                            <td><span style="font-weight: 700; color: var(--text-muted);"><?php echo htmlspecialchars($employee['id']); ?></span></td>
                            <td style="text-align: right; font-weight: 700;"><?php echo htmlspecialchars($employee['name']); ?></td>
                            <td><?php echo htmlspecialchars($employee['job_title'] ?: '-'); ?></td>
                            <td dir="ltr" style="font-family: var(--font-family-mono); font-size: 0.85rem;"><?php echo htmlspecialchars($employee['phone'] ?: '-'); ?></td>
                            <td><span class="badge" style="background: var(--bg-muted); color: var(--text-secondary);"><?php echo htmlspecialchars($employee['deleted_at']); ?></span></td>
                            <td class="action-buttons">
                                <div style="display: inline-flex; gap: 6px; align-items: center; justify-content: center;">
                                    <form method="POST" style="display:inline; margin:0;">
                                        <input type="hidden" name="restore_id" value="<?php echo htmlspecialchars($employee['id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-success" onclick="return confirm('هل أنت متأكد من استرجاع هذا العامل إلى قائمة العاملين النشطة؟');" title="استرجاع">
                                            <i class="fas fa-undo"></i> <span>استرجاع</span>
                                        </button>
                                    </form>
                                    <form method="POST" style="display:inline; margin:0;">
                                        <input type="hidden" name="permanent_delete_id" value="<?php echo htmlspecialchars($employee['id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('تحذير: هل أنت متأكد من الحذف النهائي؟ سيتم حذف العامل نهائياً ولا يمكن التراجع عن هذا الإجراء!');" title="حذف نهائي">
                                            <i class="fas fa-trash"></i> <span>حذف نهائي</span>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="padding: var(--space-6); color: var(--text-muted);">
                                <i class="fas fa-check-circle" style="font-size: 2rem; margin-bottom: var(--space-2); display: block; opacity: 0.5; color: var(--success);"></i>
                                سلة المحذوفات فارغة، لا يوجد أي عمال محذوفين حالياً.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div style="padding: var(--space-3) var(--space-4); background-color: var(--bg-subtle); border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; font-size: var(--font-size-sm); color: var(--text-muted);">
            <div><i class="fas fa-info-circle"></i> عدد المحذوفين: <?php echo count($deleted_employees); ?></div>
            <div>Sara Tex ERP</div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>