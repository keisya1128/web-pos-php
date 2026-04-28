<?php
// app/member/member_functions.php

function addPointsFromTransaction($pdo, $member_id, $total_belanja, $transaction_id, $id_toko) {
    // Dapatkan data member
    $sql = "SELECT * FROM members WHERE id = ? AND id_toko = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$member_id, $id_toko]);
    $member = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$member || $member['status'] !== 'active') {
        return false;
    }
    
    // Config level member
    $level_config = [
        'bronze' => ['bonus_poin' => 1.0],
        'silver' => ['bonus_poin' => 1.2],
        'gold' => ['bonus_poin' => 1.5],
        'platinum' => ['bonus_poin' => 2.0]
    ];
    
    $current_level = $member['level'];
    $bonus_multiplier = $level_config[$current_level]['bonus_poin'];
    
    // Hitung poin yang didapat (1 poin per Rp 1.000, dikali bonus multiplier)
    $poin_didapat = floor(($total_belanja / 1000) * $bonus_multiplier);
    
    if ($poin_didapat > 0) {
        // Update total poin di tabel members
        $new_total_poin = $member['total_poin'] + $poin_didapat;
        
        $sql = "UPDATE members SET total_poin = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$new_total_poin, $member_id]);
        
        // Update level jika diperlukan
        updateMemberLevel($pdo, $member_id, $new_total_poin);
        
        // CATAT DI TABEL member_transactions
        $sql = "INSERT INTO member_transactions 
                (member_id, transaction_id, poin_earned, poin_redeemed, total_poin_after, transaction_date) 
                VALUES (?, ?, ?, 0, ?, NOW())";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$member_id, $transaction_id, $poin_didapat, $new_total_poin]);
        
        return $poin_didapat;
    }
    
    return 0;
}

function updateMemberLevel($pdo, $member_id, $total_poin) {
    $level_config = [
        'bronze' => ['min_poin' => 0, 'max_poin' => 999, 'diskon' => 2],
        'silver' => ['min_poin' => 1000, 'max_poin' => 4999, 'diskon' => 4],
        'gold' => ['min_poin' => 5000, 'max_poin' => 9999, 'diskon' => 7],
        'platinum' => ['min_poin' => 10000, 'max_poin' => 999999, 'diskon' => 10]
    ];
    
    $new_level = 'bronze';
    foreach ($level_config as $level => $config) {
        if ($total_poin >= $config['min_poin'] && $total_poin <= $config['max_poin']) {
            $new_level = $level;
            break;
        }
    }
    
    // Update level dan diskon di database
    $sql = "UPDATE members SET level = ?, diskon_percent = ? WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$new_level, $level_config[$new_level]['diskon'], $member_id]);
    
    return $new_level;
}
?>