<?php
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../config/config.php';
$pdo = getDb();
$userId = $_SESSION['user_id'] ?? null;

// Xử lý AJAX cho hủy/hoàn thành đơn
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['cancel_order', 'complete_order'])) {
  header('Content-Type: application/json');
  $success = false;
  if (!$userId) {
    echo json_encode(['success' => false, 'msg' => 'Chưa đăng nhập']);
    exit;
  }
  $orderId = (int)($_POST['order_id'] ?? 0);
  $checkStmt = $pdo->prepare("SELECT order_status FROM orders WHERE id = ? AND user_id = ?");
  $checkStmt->execute([$orderId, $userId]);
  $status = $checkStmt->fetchColumn();

  if ($_POST['action'] === 'cancel_order' && $status === 'pending') {
    $upd = $pdo->prepare("UPDATE orders SET order_status = 'cancelled' WHERE id = ? AND user_id = ?");
    $upd->execute([$orderId, $userId]);
    $success = true;
  }
  if ($_POST['action'] === 'complete_order' && in_array($status, ['shipping', 'confirmed'])) {
    $upd = $pdo->prepare("UPDATE orders SET order_status = 'completed', payment_status = 'paid' WHERE id = ? AND user_id = ?");
    $upd->execute([$orderId, $userId]);
    $success = true;

    // Tính điểm: ví dụ 1 điểm mỗi 10.000đ
    $orderStmt = $pdo->prepare("SELECT total_amount FROM orders WHERE id = ?");
    $orderStmt->execute([$orderId]);
    $total = $orderStmt->fetchColumn();
    $addPoint = floor($total / 10000);

    // Ghi lịch sử điểm vào bảng points_history
    $insHistory = $pdo->prepare("INSERT INTO points_history (user_id, change_amount, created_at) VALUES (?, ?, NOW())");
    $insHistory->execute([$userId, $addPoint]);
  }
  echo json_encode(['success' => $success]);
  exit;
}

if (!$userId) {
  header('Location: layout.php?page=login');
  exit;
}

// Lấy danh sách đơn hàng của người dùng
$stmt = $pdo->prepare("
    SELECT
        o.id,
        o.created_at,
        o.order_status,
        o.payment_method,
        o.shipping_address,
        o.total_amount
    FROM orders o
    WHERE o.user_id = ?
    ORDER BY o.created_at DESC
");
$stmt->execute([$userId]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<link rel="stylesheet" href="../css/orders.css">

<div class="orders-container">
  <h1>Đơn hàng của tôi</h1>

  <!-- Thay thế form tìm kiếm cũ bằng đoạn này -->
  <form class="mb-4" id="order-search-form" autocomplete="off" style="max-width:500px;margin:auto;">
    <div class="input-group">
      <input type="text" class="form-control" id="order-search-input" placeholder="Tìm đơn hàng theo mã...">
      <select class="form-select" id="order-status-select" style="max-width:160px;">
        <option value="">Tất cả trạng thái</option>
        <option value="pending">Chờ xác nhận</option>
        <option value="confirmed">Đã xác nhận</option>
        <option value="shipping">Đang giao hàng</option>
        <option value="processing">Đang xử lý</option>
        <option value="completed">Đã giao hàng</option>
        <option value="cancelled">Đã hủy</option>
      </select>
      <button class="btn btn-outline-primary" type="submit"><i class="fa fa-search"></i> Tìm kiếm</button>
    </div>
  </form>

  <div id="no-orders-message" style="display:none;text-align:center;color:#888;font-size:1.1em;padding:30px;">
    <i class="fa fa-box-open" style="font-size:2em;"></i><br>
    Chưa có đơn hàng nào phù hợp
  </div>

  <?php if (empty($orders)): ?>
    <div class="no-orders">
      <p>Bạn chưa có đơn hàng nào</p>
      <a href="layout.php?page=home" class="btn-shop-now">Mua sắm ngay</a>
    </div>
  <?php else: ?>
    <div class="orders-list">
      <?php foreach ($orders as $order): 
        // Lấy chi tiết 1 lần, bao gồm item_id
        $ds = $pdo->prepare("
          SELECT oi.quantity, oi.price, oi.item_id,
                 i.name, i.image_url
          FROM order_items oi
          JOIN items i ON oi.item_id=i.id
          WHERE oi.order_id=?
        ");
        $ds->execute([$order['id']]);
        $orderItems = $ds->fetchAll(PDO::FETCH_ASSOC);
        $isCompleted = ($order['order_status']==='completed');
      ?>
        <div class="order-card">
          <div class="order-header">
            <div class="order-info">
              <h3>Đơn hàng #<?= $order['id'] ?></h3>
              <p>Đặt ngày: <?= date('d/m/Y H:i',strtotime($order['created_at'])) ?></p>
            </div>
            <div class="order-status <?= strtolower($order['order_status']) ?>">
              <?php
              $txt = [
                'pending'=>'Chờ xác nhận','confirmed'=>'Đã xác nhận',
                'shipping'=>'Đang giao hàng','processing'=>'Đang xử lý',
                'completed'=>'Đã giao hàng','cancelled'=>'Đã hủy'
              ];
              echo $txt[$order['order_status']] ?? $order['order_status'];
              ?>
            </div>
          </div>

          <div class="order-body">
            <div class="order-items">
              <?php foreach ($orderItems as $item):
                // Kiểm tra đã review món này chưa
                $chk = $pdo->prepare("
                  SELECT COUNT(*) FROM comments
                  WHERE id_account=? AND id_food=?
                ");
                $chk->execute([$userId,$item['item_id']]);
                $hasRev = $chk->fetchColumn()>0;
              ?>
                <div class="order-item">
                  <img src="../img/<?=htmlspecialchars($item['image_url'])?>"
                       alt="<?=htmlspecialchars($item['name'])?>">
                  <div class="item-info">
                    <h4><?=htmlspecialchars($item['name'])?></h4>
                    <p>Số lượng: <?=$item['quantity']?></p>
                    <p>Đơn giá: <?=number_format($item['price'],0,',','.')?> đ</p>
                  </div>

                  <?php if ($isCompleted): ?>
                    <?php if ($hasRev): ?>
                      <span class="btn-reviewed">Đã đánh giá</span>
                    <?php else: ?>
                      <button type="button"
                              class="btn-review-item"
                              onclick="location.href='item.php?id=<?=$item['item_id']?>&review=1'">
                        <i class="fa fa-star"></i> Đánh giá
                      </button>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="order-footer">
              <div class="delivery-info">
                <h4>Thông tin giao hàng</h4>
                <?php
                  $sp = explode(',',$order['shipping_address']??'');
                  $nm = trim($sp[0]??'');
                  $ph = trim($sp[1]??'');
                  $ad = implode(',',array_slice($sp,2));
                ?>
                <p><strong>Người nhận:</strong> <?=htmlspecialchars($nm)?></p>
                <p><strong>SĐT:</strong> <?=htmlspecialchars($ph)?></p>
                <p><strong>Địa chỉ:</strong> <?=htmlspecialchars($ad)?></p>
                <p><strong>Thanh toán:</strong>
                  <?= $order['payment_method']==='cod'
                      ? 'COD' : 'Chuyển khoản' ?>
                </p>
              </div>
              <div class="order-total">
                <p>Tổng tiền:
                  <span><?=number_format($order['total_amount'],0,',','.')?> đ</span>
                </p>
              </div>
            </div>
          </div>

          <div class="order-status-actions"
               data-order-id="<?=$order['id']?>"
               data-status="<?=$order['order_status']?>">
            <?php if ($order['order_status']==='pending'): ?>
              <button class="btn-cancel-order"
                      onclick="cancelOrder(<?=$order['id']?>,this)">
                <i class="fa fa-times-circle"></i> Hủy đơn
              </button>
            <?php else: ?>
              <span class="order-status-label <?=strtolower($order['order_status'])?>">
                <?= $txt[$order['order_status']] ?>
              </span>
              <?php if (in_array($order['order_status'],['shipping','confirmed'],true)): ?>
                <button class="btn-complete-order"
                        onclick="completeOrder(<?=$order['id']?>,this)">
                  <i class="fa fa-check-circle"></i> Đã nhận hàng
                </button>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<style>
  .order-status-actions {
    display: flex;
    align-items: center;
    gap: 12px;
    justify-content: flex-end;
    min-height: 40px;
    margin: 20px;
  }

  .order-status-label {
    font-weight: 600;
    font-size: 1rem;
    padding: 6px 18px;
    border-radius: 18px;
    background: #f5f5f5;
    color: #2d4c2a;
    margin-right: 0;
  }

  .order-status-label.completed {
    background: #eafbe7;
    color: #27ae60;
  }

  .order-status-label.cancelled {
    background: #fbeaea;
    color: #e74c3c;
  }

  .order-status-label.shipping {
    background: #eaf3fb;
    color: #2980b9;
  }

  .order-status-label.confirmed {
    background: #f7fbe9;
    color: #f39c12;
  }

  .order-status-label.processing {
    background: #f7fbe9;
    color: #8e44ad;
  }

  .order-status-label.pending {
    background: #fffbe9;
    color: #f39c12;
  }

  .btn-cancel-order,
  .btn-complete-order {
    border: none;
    outline: none;
    background: #e74c3c;
    color: #fff;
    font-weight: 500;
    font-size: 0.98rem;
    border-radius: 18px;
    padding: 7px 18px 7px 14px;
    cursor: pointer;
    transition: background 0.2s, box-shadow 0.2s;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 20px;
  }

  .btn-cancel-order i {
    color: #fff;
    font-size: 1.1em;
  }

  .btn-cancel-order:hover {
    background: #c0392b;
  }

  .btn-complete-order {
    background: #27ae60;
  }

  .btn-complete-order i {
    color: #fff;
    font-size: 1.1em;
  }

  .btn-complete-order:hover {
    background: #219150;
  }

  #order-search-form .input-group {
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.07);
    border-radius: 24px;
    overflow: hidden;
    background: #fff;
    margin-bottom: 24px;
  }

  #order-search-form input,
  #order-search-form select,
  #order-search-form button {
    border: none;
    border-radius: 0;
    font-size: 1rem;
    min-height: 44px;
    box-shadow: none;
  }

  #order-search-form input {
    flex: 2;
    padding-left: 18px;
  }

  #order-search-form select {
    flex: 1;
  }

  #order-search-form button {
    background: #27ae60;
    color: #fff;
    font-weight: 500;
    min-width: 117px;
    transition: background .2s;
  }

  #order-search-form button:hover {
    background: #219150;
  }
  .btn-review-item {
  background:#28a745;color:#fff;border:none;
  padding:6px 12px;border-radius:4px;
  cursor:pointer;margin-left:auto;
}
.btn-review-item i {margin-right:4px;}
.btn-review-item:hover {background:#218838;}

.btn-reviewed {
  display:inline-block;padding:6px 12px;
  background:#6c757d;color:#fff;border-radius:4px;
  margin-left:auto;
}

.order-item {
  display:flex;align-items:center;gap:1rem;
  padding:0.75rem;background:#f8f8f8;border-radius:8px;
}
.order-items .order-item + .order-item {margin-top:0.75rem;}
</style>

<script>
  function cancelOrder(orderId, btn) {
    if (!confirm('Bạn chắc chắn muốn hủy đơn hàng này?')) return;
    btn.disabled = true;
    fetch('orders.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: 'action=cancel_order&order_id=' + orderId
      })
      .then(response => response.json())
      .then(data => {
        btn.disabled = false;
        if (data.success) {
          // Cập nhật giao diện người dùng
          const orderCard = btn.closest('.order-card');
          orderCard.querySelector('.order-status').textContent = 'Đã hủy';
          orderCard.querySelector('.order-status').className = 'order-status cancelled';
          btn.remove();
        } else {
          alert('Đã có lỗi xảy ra. Vui lòng thử lại sau.');
        }
      })
      .catch(error => {
        btn.disabled = false;
        console.error('Error:', error);
        alert('Đã có lỗi xảy ra. Vui lòng thử lại sau.');
      });
  }

  function completeOrder(orderId, btn) {
    if (!confirm('Xác nhận đã nhận hàng?')) return;
    btn.disabled = true;
    fetch('orders.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: 'action=complete_order&order_id=' + orderId
      })
      .then(response => response.json())
      .then(data => {
        btn.disabled = false;
        if (data.success) {
          const orderCard = btn.closest('.order-card');
          // Cập nhật trạng thái chính
          const statusDiv = orderCard.querySelector('.order-status');
          if (statusDiv) {
            statusDiv.textContent = 'Đã giao hàng';
            statusDiv.className = 'order-status completed';
          }
          // Cập nhật label trạng thái nếu có
          const statusLabel = orderCard.querySelector('.order-status-label');
          if (statusLabel) {
            statusLabel.textContent = 'Đã giao hàng';
            statusLabel.className = 'order-status-label completed';
          }
          // Ẩn nút
          btn.remove();
        } else {
          alert('Đã có lỗi xảy ra. Vui lòng thử lại sau.');
        }
      })
      .catch(error => {
        btn.disabled = false;
        console.error('Error:', error);
        alert('Đã có lỗi xảy ra. Vui lòng thử lại sau.');
      });
  }

  document.getElementById('order-search-form').onsubmit = function(e) {
    e.preventDefault();
    const keyword = document.getElementById('order-search-input').value.trim().toLowerCase();
    const status = document.getElementById('order-status-select').value;
    let count = 0;
    document.querySelectorAll('.order-card').forEach(card => {
      const text = card.textContent.toLowerCase();
      const cardStatus = card.querySelector('.order-status')?.className || '';
      const matchKeyword = !keyword || text.includes(keyword);
      const matchStatus = !status || cardStatus.includes(status);
      const show = matchKeyword && matchStatus;
      card.style.display = show ? '' : 'none';
      if (show) count++;
    });
    document.getElementById('no-orders-message').style.display = count === 0 ? '' : 'none';
  };
</script>