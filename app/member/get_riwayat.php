<?php
// member/get_riwayat.php
require_once '../config/database.php';

// Check login tanpa memanggil session_start() lagi
if (!isset($_SESSION['user_id'])) {
    die('Akses ditolak');
}

if ($_POST['action'] === 'get_riwayat' && isset($_POST['member_id'])) {
    $member_id = intval($_POST['member_id']);
    
    // Ambil id_toko dari session
    $id_toko = $_SESSION['id_toko'] ?? null;
    if (!$id_toko) {
        // Jika tidak ada di session, ambil dari database menggunakan fungsi yang sudah ada di database.php
        $user_info = getUserInfo($pdo, $_SESSION['user_id']);
        $id_toko = $user_info['id_toko'] ?? null;
    }
    
    // Pastikan id_toko ada sebelum query
    if (!$id_toko) {
        echo '<div style="text-align: center; padding: 2rem; color: #dc2626;">';
        echo '<div style="font-size: 2rem; margin-bottom: 1rem;">❌</div>';
        echo '<p>Error: Tidak dapat mengidentifikasi toko</p>';
        echo '</div>';
        exit;
    }
    
    $sql = "SELECT mt.*, m.nama_member 
            FROM member_transactions mt 
            JOIN members m ON mt.member_id = m.id 
            WHERE mt.member_id = ? AND m.id_toko = ?
            ORDER BY mt.transaction_date DESC 
            LIMIT 20";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$member_id, $id_toko]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($transactions)) {
        echo '<div style="text-align: center; padding: 2rem; color: #666;">';
        echo '<div style="font-size: 3rem; margin-bottom: 1rem;">📝</div>';
        echo '<h4 style="margin-bottom: 0.5rem; color: #374151;">Belum Ada Riwayat Transaksi</h4>';
        echo '<p style="color: #6b7280;">Member ini belum memiliki riwayat transaksi poin.</p>';
        echo '</div>';
    } else {
        echo '<h4 style="margin-bottom: 1rem; color: #374151;">Riwayat Transaksi Terakhir</h4>';
        echo '<div style="overflow-x: auto;">';
        echo '<table style="width: 100%; border-collapse: collapse; font-size: 0.9rem; background: white; border-radius: 8px; overflow: hidden;">';
        echo '<thead>';
        echo '<tr style="background: #f8fafc;">';
        echo '<th style="padding: 0.75rem; border-bottom: 2px solid #e2e8f0; text-align: left; font-weight: 600;">Tanggal</th>';
        echo '<th style="padding: 0.75rem; border-bottom: 2px solid #e2e8f0; text-align: left; font-weight: 600;">ID Transaksi</th>';
        echo '<th style="padding: 0.75rem; border-bottom: 2px solid #e2e8f0; text-align: left; font-weight: 600;">Poin Didapat</th>';
        echo '<th style="padding: 0.75rem; border-bottom: 2px solid #e2e8f0; text-align: left; font-weight: 600;">Poin Dipakai</th>';
        echo '<th style="padding: 0.75rem; border-bottom: 2px solid #e2e8f0; text-align: left; font-weight: 600;">Total Poin</th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody>';
        
        foreach ($transactions as $transaction) {
            echo '<tr style="border-bottom: 1px solid #e2e8f0;">';
            echo '<td style="padding: 0.75rem;">' . date('d/m/Y H:i', strtotime($transaction['transaction_date'])) . '</td>';
            echo '<td style="padding: 0.75rem; font-family: monospace; font-size: 0.85rem;">' . htmlspecialchars($transaction['transaction_id']) . '</td>';
            echo '<td style="padding: 0.75rem; color: #059669; font-weight: 600;">+' . number_format($transaction['poin_earned']) . '</td>';
            echo '<td style="padding: 0.75rem; color: ' . ($transaction['poin_redeemed'] > 0 ? '#dc2626' : '#6b7280') . '; font-weight: 600;">' . ($transaction['poin_redeemed'] > 0 ? '-' . number_format($transaction['poin_redeemed']) : '0') . '</td>';
            echo '<td style="padding: 0.75rem; font-weight: 700; color: #1e40af;">' . number_format($transaction['total_poin_after']) . '</td>';
            echo '</tr>';
        }
        
        echo '</tbody>';
        echo '</table>';
        echo '</div>';
        
        // Info summary
        $total_earned = array_sum(array_column($transactions, 'poin_earned'));
        $total_redeemed = array_sum(array_column($transactions, 'poin_redeemed'));
        $net_poin = $total_earned - $total_redeemed;
        
        echo '<div style="margin-top: 1.5rem; padding: 1rem; background: #f0fdf4; border-radius: 8px; border: 1px solid #bbf7d0;">';
        echo '<div style="display: flex; justify-content: space-between; font-size: 0.9rem; flex-wrap: wrap; gap: 0.5rem;">';
        echo '<span><strong>Total Poin Didapat:</strong> <span style="color: #059669; font-weight: 700;">+' . number_format($total_earned) . '</span></span>';
        echo '<span><strong>Total Poin Dipakai:</strong> <span style="color: #dc2626; font-weight: 700;">-' . number_format($total_redeemed) . '</span></span>';
        echo '<span><strong>Net Poin:</strong> <span style="color: #1e40af; font-weight: 700;">' . ($net_poin >= 0 ? '+' : '') . number_format($net_poin) . '</span></span>';
        echo '</div>';
        echo '</div>';
        
        // Info jumlah transaksi
        echo '<div style="margin-top: 0.5rem; text-align: center; color: #6b7280; font-size: 0.85rem;">';
        echo 'Menampilkan ' . count($transactions) . ' transaksi terakhir';
        echo '</div>';
    }
} else {
    echo '<div style="text-align: center; padding: 2rem; color: #dc2626;">';
    echo '<div style="font-size: 2rem; margin-bottom: 1rem;">❌</div>';
    echo '<p>Error: Parameter tidak valid</p>';
    echo '</div>';
}
?>