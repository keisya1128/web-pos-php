<?php
require_once 'config/database.php';

// Mulai session jika belum dimulai
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_POST) {
    $username = $_POST['username'];
    $password = $_POST['password'];
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND status = 'active'");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id_user'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
        $_SESSION['role'] = $user['id_level'];
        $_SESSION['perusahaan_id'] = $user['id_perusahaan'];
        $_SESSION['toko_id'] = $user['id_toko'];
        
        // Update last login
        $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id_user = ?")->execute([$user['id_user']]);
        
        // Simpan status login sukses di session untuk loading screen
        $_SESSION['login_success'] = true;
        
        header('Location: dashboard.php');
        exit();
    } else {
        $error = "Username atau password salah";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Login - Kasir Multi Tenant</title>
  <style>
    /* ===== Theme Emerald Green ===== */
    :root{
      --primary-50:#ecfdf5; --primary-100:#d1fae5; --primary-200:#a7f3d0; --primary-300:#6ee7b7;
      --primary-400:#34d399; --primary-500:#10b981; --primary-600:#059669; --primary-700:#047857;
      --primary-800:#065f46; --primary-900:#064e3b;
      --gray-50:#f8fafc; --gray-100:#f1f5f9; --gray-200:#e2e8f0; --gray-300:#cbd5e1;
      --gray-400:#94a3b8; --gray-500:#64748b; --gray-600:#475569; --gray-700:#334155;
      --gray-800:#1e293b; --gray-900:#0f172a;

      --bg-page: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 50%, #f8fafc 100%);
      --card-bg: rgba(255,255,255,0.92);
      --card-border: rgba(255,255,255,0.7);
      --card-shadow: 0 18px 50px rgba(5,150,105,0.15);
      --danger:#ef4444;
    }

    *{box-sizing:border-box;margin:0;padding:0}
    html,body{height:100%}
    body{
      font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
      background: var(--bg-page);
      color: var(--gray-800);
      -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale;
      display:flex; align-items:center; justify-content:center; padding:24px;
      position: relative;
    }

    /* ==== Wrapper ==== */
    .auth{
      width:100%; max-width: 420px;
      background: var(--card-bg);
      backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
      border:1px solid var(--card-border);
      border-radius: 20px;
      box-shadow: var(--card-shadow);
      overflow:hidden;
      animation: in .25s ease-out;
      position: relative;
      z-index: 10;
    }
    @keyframes in{from{opacity:0;transform:translateY(8px)} to{opacity:1;transform:translateY(0)}}

    .auth-header{
      padding: 22px 24px 0;
      display:flex; align-items:center; gap:12px; justify-content:center; flex-direction:column;
      text-align:center;
      position: relative;
    }

    /* ===== LOGO ALTERNATIF ===== */
    
    /* Logo 1: Modern Cash Register */
    .logo-cash {
      width: 70px;
      height: 70px;
      background: linear-gradient(135deg, var(--primary-500), var(--primary-700));
      border-radius: 16px;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      box-shadow: 0 12px 30px rgba(16,185,129,.3);
      animation: logo-float 3s ease-in-out infinite;
    }
    
    .logo-cash::before {
      content: '';
      position: absolute;
      width: 40px;
      height: 25px;
      background: white;
      border-radius: 6px;
      top: 15px;
    }
    
    .logo-cash::after {
      content: '';
      position: absolute;
      width: 30px;
      height: 8px;
      background: white;
      border-radius: 4px;
      bottom: 15px;
    }
    
    .logo-cash .display {
      position: absolute;
      width: 25px;
      height: 12px;
      background: var(--primary-800);
      border-radius: 3px;
      top: 18px;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    
    .logo-cash .display::before {
      content: '888';
      color: #34d399;
      font-size: 6px;
      font-weight: 900;
      letter-spacing: 1px;
    }
    
    .logo-cash .button {
      position: absolute;
      width: 8px;
      height: 8px;
      background: white;
      border-radius: 50%;
      bottom: 18px;
      left: 50%;
      transform: translateX(-50%);
    }

    /* Logo 2: Elegant K with Pattern */
    .logo-elegant {
      width: 70px;
      height: 70px;
      background: conic-gradient(from 45deg, var(--primary-400), var(--primary-600), var(--primary-400));
      border-radius: 18px;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      overflow: hidden;
      box-shadow: 0 12px 30px rgba(16,185,129,.25);
      animation: logo-rotate 4s linear infinite;
    }
    
    .logo-elegant::before {
      content: 'K';
      font-size: 28px;
      font-weight: 900;
      color: white;
      text-shadow: 0 2px 4px rgba(0,0,0,.2);
      z-index: 2;
    }
    
    .logo-elegant::after {
      content: '';
      position: absolute;
      width: 100%;
      height: 100%;
      background: linear-gradient(45deg, transparent 40%, rgba(255,255,255,.3) 50%, transparent 60%);
      animation: logo-shine 3s ease-in-out infinite;
    }
    
    @keyframes logo-rotate {
      from { transform: rotate(0deg); }
      to { transform: rotate(360deg); }
    }
    
    @keyframes logo-shine {
      0%, 100% { transform: translateX(-100%); }
      50% { transform: translateX(100%); }
    }

    /* Logo 3: Receipt with Coin */
    .logo-receipt {
      width: 70px;
      height: 70px;
      background: linear-gradient(135deg, var(--primary-400), var(--primary-600));
      border-radius: 16px;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      box-shadow: 0 12px 30px rgba(16,185,129,.25);
      animation: logo-bounce 2s ease-in-out infinite;
    }
    
    .logo-receipt .paper {
      width: 35px;
      height: 45px;
      background: white;
      border-radius: 4px;
      position: relative;
      overflow: hidden;
    }
    
    .logo-receipt .paper::before {
      content: '';
      position: absolute;
      width: 100%;
      height: 4px;
      background: var(--primary-200);
      top: 8px;
      left: 0;
    }
    
    .logo-receipt .paper::after {
      content: '';
      position: absolute;
      width: 80%;
      height: 4px;
      background: var(--primary-200);
      top: 16px;
      left: 10%;
    }
    
    .logo-receipt .coin {
      position: absolute;
      width: 20px;
      height: 20px;
      background: linear-gradient(45deg, #fbbf24, #f59e0b);
      border-radius: 50%;
      bottom: -5px;
      right: -5px;
      box-shadow: 0 4px 8px rgba(0,0,0,.2);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 8px;
      font-weight: 900;
      color: #92400e;
    }
    
    @keyframes logo-bounce {
      0%, 100% { transform: translateY(0); }
      50% { transform: translateY(-5px); }
    }

    /* Logo 4: Shield with Checkmark */
    .logo-shield {
      width: 70px;
      height: 70px;
      background: linear-gradient(135deg, var(--primary-500), var(--primary-700));
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      box-shadow: 0 12px 30px rgba(16,185,129,.3);
      animation: logo-pulse 2s ease-in-out infinite;
    }
    
    .logo-shield::before {
      content: '';
      position: absolute;
      width: 50px;
      height: 60px;
      background: white;
      clip-path: polygon(50% 0%, 100% 25%, 100% 75%, 50% 100%, 0% 75%, 0% 25%);
    }
    
    .logo-shield::after {
      content: '✓';
      position: absolute;
      font-size: 20px;
      font-weight: 900;
      color: var(--primary-600);
      z-index: 2;
    }
    
    @keyframes logo-pulse {
      0%, 100% { transform: scale(1); }
      50% { transform: scale(1.05); }
    }

    /* Logo 5: Modern K with Gradient */
    .logo-modern {
      width: 70px;
      height: 70px;
      background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
      border-radius: 20px;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      overflow: hidden;
      box-shadow: 0 12px 30px rgba(102,126,234,.25);
      animation: logo-gradient 4s ease infinite;
    }
    
    .logo-modern::before {
      content: 'K';
      font-size: 32px;
      font-weight: 900;
      color: white;
      text-shadow: 0 2px 4px rgba(0,0,0,.2);
      z-index: 2;
    }
    
    .logo-modern::after {
      content: '';
      position: absolute;
      width: 150%;
      height: 150%;
      background: conic-gradient(from 0deg, transparent, rgba(255,255,255,.4), transparent);
      animation: logo-spin 3s linear infinite;
    }
    
    @keyframes logo-gradient {
      0%, 100% { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
      50% { background: linear-gradient(135deg, #764ba2 0%, #667eea 100%); }
    }
    
    @keyframes logo-spin {
      from { transform: rotate(0deg); }
      to { transform: rotate(360deg); }
    }

    .title{font-size:1.35rem; font-weight:800; color:var(--primary-800); margin-top:8px}
    .subtitle{color:var(--gray-600); font-size:.95rem; margin-top:4px; padding:0 18px 8px}

    .auth-body{padding: 18px 20px 20px}

    /* ==== Alert error ==== */
    .alert{
      border:1px solid #fecaca; background:#fef2f2; color:#b91c1c;
      border-radius:12px; padding:12px 14px; font-size:.92rem;
      display:flex; gap:.6rem; align-items:flex-start; margin-bottom:12px;
      animation: shake 0.5s ease-in-out;
    }
    @keyframes shake {
      0%, 100% { transform: translateX(0); }
      10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
      20%, 40%, 60%, 80% { transform: translateX(5px); }
    }
    .alert svg{min-width:18px}

    /* ==== Form ==== */
    .form-group{display:flex; flex-direction:column; gap:6px; margin-bottom:12px}
    label{font-size:.9rem; color:var(--gray-600); font-weight:600}
    .input{
      display:flex; align-items:center; gap:.5rem;
      background:#fff;
      border:1px solid var(--gray-200);
      border-radius:12px;
      padding:.75rem .9rem;
      transition: .15s border-color, .15s box-shadow, .15s background-color;
    }
    .input:focus-within{
      border-color: var(--primary-300);
      box-shadow: 0 0 0 4px rgba(16,185,129,.12);
      background: rgba(255,255,255,.95);
    }
    .input input{
      outline:none; border:none; width:100%; background:transparent; color:var(--gray-800);
      font-size: .98rem;
    }
    .input .toggle{
      border:1px solid var(--gray-200); background:#fff;
      border-radius:10px; padding:6px; cursor:pointer;
      transition: all 0.2s ease;
    }
    .input .toggle:hover{
      background: var(--primary-50); border-color: var(--primary-300);
    }

    .row{display:flex; align-items:center; justify-content:space-between; gap:8px; margin:6px 2px 2px}
    .row .remember{display:flex; align-items:center; gap:8px; color:var(--gray-600); font-size:.9rem}
    .row a{color:var(--primary-700); text-decoration:none; font-weight:600}
    .row a:hover{text-decoration:underline}

    .btn{
      width:100%; display:inline-flex; align-items:center; justify-content:center; gap:.6rem;
      padding:.8rem 1rem; margin-top:10px;
      background: var(--primary-600); color:#fff; border:none; border-radius:12px;
      font-weight:800; font-size:1rem; cursor:pointer;
      box-shadow: 0 10px 24px rgba(5,150,105,.18);
      transition:.15s transform, .15s background;
      position: relative;
      overflow: hidden;
    }
    .btn:hover{ background: var(--primary-700); transform: translateY(-1px) }
    .btn:active{ transform: translateY(0) }
    .btn::after {
      content: '';
      position: absolute;
      top: 50%;
      left: 50%;
      width: 5px;
      height: 5px;
      background: rgba(255, 255, 255, 0.5);
      opacity: 0;
      border-radius: 100%;
      transform: scale(1, 1) translate(-50%);
      transform-origin: 50% 50%;
    }
    .btn:focus:not(:active)::after {
      animation: ripple 1s ease-out;
    }
    @keyframes ripple {
      0% {
        transform: scale(0, 0);
        opacity: 0.5;
      }
      100% {
        transform: scale(20, 20);
        opacity: 0;
      }
    }

    .auth-footer{
      padding: 14px 20px 18px; text-align:center; color:var(--gray-600); font-size:.9rem;
      background: rgba(255,255,255,.6); border-top:1px solid var(--card-border);
    }

    /* Loading Overlay - Enhanced Version */
    .loading-overlay {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: linear-gradient(135deg, var(--primary-700) 0%, var(--primary-900) 100%);
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      z-index: 9999;
      opacity: 0;
      visibility: hidden;
      transition: opacity 0.5s ease, visibility 0.5s ease;
    }
    
    .loading-overlay.active {
      opacity: 1;
      visibility: visible;
    }
    
    .loading-container {
      text-align: center;
      color: white;
      max-width: 400px;
      padding: 0 20px;
    }
    
    .loading-logo {
      width: 80px;
      height: 80px;
      background: rgba(255, 255, 255, 0.2);
      border-radius: 20px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 30px;
      font-size: 32px;
      font-weight: 800;
      color: white;
      box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
      animation: logo-float 3s ease-in-out infinite;
    }
    
    @keyframes logo-float {
      0%, 100% { transform: translateY(0) rotate(0deg); }
      25% { transform: translateY(-10px) rotate(2deg); }
      75% { transform: translateY(-5px) rotate(-2deg); }
    }
    
    .loading-title {
      font-size: 2rem;
      font-weight: 800;
      margin-bottom: 10px;
      background: linear-gradient(90deg, #fff, #ecfdf5, #fff);
      background-size: 200% 100%;
      -webkit-background-clip: text;
      background-clip: text;
      -webkit-text-fill-color: transparent;
      animation: shimmer 3s infinite linear;
    }
    
    @keyframes shimmer {
      0% { background-position: -200% 0; }
      100% { background-position: 200% 0; }
    }
    
    .loading-subtitle {
      font-size: 1.1rem;
      margin-bottom: 40px;
      opacity: 0.9;
    }
    
    .loading-progress {
      width: 100%;
      height: 6px;
      background: rgba(255, 255, 255, 0.2);
      border-radius: 10px;
      overflow: hidden;
      margin-bottom: 20px;
      position: relative;
    }
    
    .loading-progress-bar {
      height: 100%;
      width: 0%;
      background: linear-gradient(90deg, #34d399, #10b981, #34d399);
      border-radius: 10px;
      animation: progress-load 8s ease-in-out;
      position: relative;
      overflow: hidden;
    }
    
    .loading-progress-bar::after {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.4), transparent);
      animation: progress-shine 2s infinite;
    }
    
    @keyframes progress-load {
      0% { width: 0%; }
      20% { width: 30%; }
      40% { width: 50%; }
      60% { width: 70%; }
      80% { width: 85%; }
      90% { width: 92%; }
      100% { width: 100%; }
    }
    
    @keyframes progress-shine {
      0% { transform: translateX(-100%); }
      100% { transform: translateX(100%); }
    }
    
    .loading-steps {
      display: flex;
      justify-content: space-between;
      width: 100%;
      margin-bottom: 30px;
      font-size: 0.85rem;
      opacity: 0.8;
    }
    
    .loading-step {
      flex: 1;
      text-align: center;
      position: relative;
      padding-top: 25px;
    }
    
    .loading-step::before {
      content: '';
      position: absolute;
      top: 0;
      left: 50%;
      transform: translateX(-50%);
      width: 12px;
      height: 12px;
      background: rgba(255, 255, 255, 0.3);
      border-radius: 50%;
      transition: all 0.5s ease;
    }
    
    .loading-step.active::before {
      background: #34d399;
      box-shadow: 0 0 10px #34d399;
    }
    
    .loading-step.completed::before {
      background: #34d399;
      box-shadow: 0 0 10px #34d399;
    }
    
    .loading-step.completed::after {
      content: '✓';
      position: absolute;
      top: -2px;
      left: 50%;
      transform: translateX(-50%);
      color: white;
      font-size: 10px;
      font-weight: bold;
    }
    
    .loading-spinner {
      width: 50px;
      height: 50px;
      border: 3px solid rgba(255, 255, 255, 0.2);
      border-radius: 50%;
      border-top-color: white;
      animation: spin 1.5s linear infinite;
      margin: 20px auto;
    }
    
    @keyframes spin {
      to { transform: rotate(360deg); }
    }
    
    .loading-message {
      font-size: 0.95rem;
      margin-top: 20px;
      opacity: 0.8;
      min-height: 24px;
    }

    /* Background decoration */
    .bg-decoration {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      overflow: hidden;
      z-index: 1;
    }
    
    .bg-shape {
      position: absolute;
      border-radius: 50%;
      background: rgba(16, 185, 129, 0.1);
    }
    
    .shape-1 {
      width: 300px;
      height: 300px;
      top: -150px;
      right: -100px;
    }
    
    .shape-2 {
      width: 200px;
      height: 200px;
      bottom: -80px;
      left: -80px;
    }
    
    .shape-3 {
      width: 150px;
      height: 150px;
      top: 50%;
      left: 10%;
    }

    /* Small */
    @media (max-width:420px){
      .auth{border-radius:16px}
      .auth-body{padding:16px}
      .title{font-size:1.2rem}
      .shape-1, .shape-2, .shape-3 { display: none; }
      
      .loading-title {
        font-size: 1.6rem;
      }
      
      .loading-subtitle {
        font-size: 1rem;
      }
    }
  </style>
</head>
<body>
  <!-- Background decoration -->
  <div class="bg-decoration">
    <div class="bg-shape shape-1"></div>
    <div class="bg-shape shape-2"></div>
    <div class="bg-shape shape-3"></div>
  </div>

  <!-- Enhanced Loading Overlay -->
  <div class="loading-overlay" id="loadingOverlay">
    <div class="loading-container">
      <div class="loading-logo">K</div>
      <h1 class="loading-title">Kasir Multi Tenant</h1>
      <p class="loading-subtitle">Mempersiapkan dashboard Anda...</p>
      
      <div class="loading-progress">
        <div class="loading-progress-bar" id="progressBar"></div>
      </div>
      
      <div class="loading-steps">
        <div class="loading-step completed" id="step1">Verifikasi</div>
        <div class="loading-step active" id="step2">Loading Data</div>
        <div class="loading-step" id="step3">Menyiapkan UI</div>
        <div class="loading-step" id="step4">Selesai</div>
      </div>
      
      <div class="loading-spinner"></div>
      <div class="loading-message" id="loadingMessage">Memverifikasi kredensial...</div>
    </div>
  </div>

  <div class="auth">
    <div class="auth-header">
      <!-- Pilih salah satu logo di bawah ini dengan mengganti class-nya -->
      
      <!-- Logo 1: Modern Cash Register -->
      <div class="logo-cash">
        <div class="display"></div>
        <div class="button"></div>
      </div>
      
      <!-- Logo 2: Elegant K with Pattern -->
      <!-- <div class="logo-elegant"></div> -->
      
      <!-- Logo 3: Receipt with Coin -->
      <!-- <div class="logo-receipt">
        <div class="paper"></div>
        <div class="coin">Rp</div>
      </div> -->
      
      <!-- Logo 4: Shield with Checkmark -->
      <!-- <div class="logo-shield"></div> -->
      
      <!-- Logo 5: Modern K with Gradient -->
      <!-- <div class="logo-modern"></div> -->
      
      <div class="title">Login Kasir</div>
      <div class="subtitle">Silakan masuk untuk mengakses dashboard Kasir Multi Tenant</div>
    </div>

    <div class="auth-body">
      <?php if (isset($error)): ?>
        <div class="alert" role="alert" aria-live="polite">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
            <path d="M12 9v4"/><path d="M12 17h.01"/>
          </svg>
          <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" autocomplete="off" id="loginForm">
        <div class="form-group">
          <label for="username">Username</label>
          <div class="input">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <circle cx="12" cy="7" r="4"/><path d="M6 21v-2a6 6 0 0 1 12 0v2"/>
            </svg>
            <input id="username" type="text" name="username" required autofocus autocomplete="username" placeholder="masukkan username">
          </div>
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <div class="input">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="••••••••">
            <button type="button" class="toggle" aria-label="Tampilkan/sembunyikan password" onclick="togglePasswordVisibility(this)">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>
              </svg>
            </button>
          </div>
        </div>

        <div class="row">
          <label class="remember">
            <input type="checkbox" style="accent-color: var(--primary-600)"/> Ingat saya
          </label>
          <a href="#" onclick="alert('Hubungi admin untuk reset password.');return false;">Lupa password?</a>
        </div>

        <button class="btn" type="submit" id="loginButton">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path d="M22 12H13"/><path d="M15 5l7 7-7 7"/><path d="M2 19V5"/>
          </svg>
          Login
        </button>
      </form>
    </div>

    <div class="auth-footer">
      &copy; <?= date('Y') ?> Kasir Multi Tenant
    </div>
  </div>

  <script>
    // Toggle password visibility
    function togglePasswordVisibility(button) {
      const passwordInput = document.getElementById('password');
      const isPassword = passwordInput.type === 'password';
      
      passwordInput.type = isPassword ? 'text' : 'password';
      button.setAttribute('aria-pressed', isPassword);
      
      // Update icon
      const icon = button.querySelector('svg');
      if (isPassword) {
        icon.innerHTML = '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/>';
      } else {
        icon.innerHTML = '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>';
      }
    }
    
    // Enhanced loading animation with steps
    function startLoadingAnimation() {
      const overlay = document.getElementById('loadingOverlay');
      const progressBar = document.getElementById('progressBar');
      const loadingMessage = document.getElementById('loadingMessage');
      const steps = [
        { id: 'step1', message: 'Memverifikasi kredensial...', delay: 1000 },
        { id: 'step2', message: 'Memuat data pengguna...', delay: 2500 },
        { id: 'step3', message: 'Menyiapkan antarmuka...', delay: 4500 },
        { id: 'step4', message: 'Mengarahkan ke dashboard...', delay: 7000 }
      ];
      
      // Show loading overlay
      overlay.classList.add('active');
      
      // Animate progress bar (8 seconds total)
      progressBar.style.animation = 'progress-load 8s ease-in-out';
      
      // Update steps and messages
      steps.forEach((step, index) => {
        setTimeout(() => {
          // Update current step
          document.getElementById(step.id).classList.add('completed');
          
          // Update next step to active if exists
          if (index < steps.length - 1) {
            document.getElementById(steps[index + 1].id).classList.add('active');
          }
          
          // Update message
          loadingMessage.textContent = step.message;
          
        }, step.delay);
      });
      
      // If still on page after 8 seconds (redirect failed), show error
      setTimeout(() => {
        if (window.location.href.indexOf('login') > -1) {
          loadingMessage.textContent = 'Redirect gagal, memuat ulang...';
          setTimeout(() => {
            window.location.reload();
          }, 2000);
        }
      }, 8000);
    }
    
    // Form submission with enhanced loading screen
    document.getElementById('loginForm').addEventListener('submit', function(e) {
      // Validasi form
      const username = document.getElementById('username').value.trim();
      const password = document.getElementById('password').value.trim();
      
      if (!username || !password) {
        e.preventDefault();
        alert('Harap isi username dan password');
        return;
      }
      
      // Start the enhanced loading animation
      startLoadingAnimation();
      
      // Allow form submission to proceed
      // The PHP redirect will happen normally
    });
    
    // Efek ripple pada tombol
    document.getElementById('loginButton').addEventListener('click', function(e) {
      // Efek ripple sudah di-handle oleh CSS
    });
    
    // Animasi input focus
    const inputs = document.querySelectorAll('.input input');
    inputs.forEach(input => {
      input.addEventListener('focus', function() {
        this.parentElement.classList.add('focused');
      });
      
      input.addEventListener('blur', function() {
        this.parentElement.classList.remove('focused');
      });
    });
  </script>
</body>
</html>