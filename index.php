<?php
// Configuração opcional: pode definir um token padrão ou deixar vindo de variável de ambiente
$base64Value = $_ENV['API_TOKEN'] ?? '';
error_reporting(0);

// =============================================
// GERENCIAMENTO DE SITES (EMBUTIDO NO INDEX)
// =============================================
$action = $_GET['action'] ?? '';

if ($action === 'get_sites') {
    $file = 'shopify_sites.txt';
    if (file_exists($file)) {
        $sites = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        echo json_encode($sites);
    } else {
        echo json_encode([]);
    }
    exit;
}

if ($action === 'add_sites') {
    $sites = $_POST['sites'] ?? '';
    if (empty($sites)) {
        echo json_encode(['error' => 'Nenhum site fornecido']);
        exit;
    }
    
    $file = 'shopify_sites.txt';
    $existing = file_exists($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    
    $sitesArray = explode("\n", $sites);
    $added = 0;
    $duplicates = 0;
    
    foreach ($sitesArray as $site) {
        $site = trim(str_replace(['http://', 'https://'], '', $site));
        if (empty($site)) continue;
        
        if (!in_array($site, $existing)) {
            $existing[] = $site;
            $added++;
        } else {
            $duplicates++;
        }
    }
    
    file_put_contents($file, implode(PHP_EOL, $existing) . PHP_EOL);
    
    echo json_encode([
        'success' => true,
        'added' => $added,
        'duplicates' => $duplicates,
        'total' => count($existing)
    ]);
    exit;
}

if ($action === 'remove_site') {
    $site = $_POST['site'] ?? '';
    if (empty($site)) {
        echo json_encode(['error' => 'Site vazio']);
        exit;
    }
    $file = 'shopify_sites.txt';
    if (!file_exists($file)) {
        echo json_encode(['error' => 'Arquivo não encontrado']);
        exit;
    }
    $sites = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $sites = array_filter($sites, function($s) use ($site) {
        return trim($s) !== trim($site);
    });
    file_put_contents($file, implode(PHP_EOL, $sites) . PHP_EOL);
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'clear_sites') {
    $file = 'shopify_sites.txt';
    if (file_exists($file)) {
        file_put_contents($file, '');
    }
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'check_site') {
    $site = $_POST['site'] ?? '';
    if (empty($site)) {
        echo json_encode(['error' => 'Site vazio']);
        exit;
    }
    
    $site = trim(str_replace(['http://', 'https://'], '', $site));
    $url = 'https://' . $site . '/products.json';
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    $result = ['site' => $site, 'status' => 'unknown'];
    
    // Verifica se é Shopify
    $isShopify = false;
    $hasCaptcha = false;
    $isAvailable = false;
    
    if ($response !== false && $httpCode === 200) {
        // Verifica se é JSON válido com products
        $json = json_decode($response, true);
        if ($json && isset($json['products'])) {
            $isShopify = true;
            $isAvailable = true;
            $result['status'] = 'shopify';
            $result['message'] = '✅ Shopify válido';
            $result['products'] = count($json['products']);
        } else {
            // Pode ser HTML ou outro
            if (strpos($response, '<!DOCTYPE html') !== false || strpos($response, '<html') !== false) {
                // Verifica se tem CAPTCHA
                if (strpos($response, 'captcha') !== false || 
                    strpos($response, 'cf-challenge') !== false || 
                    strpos($response, 'recaptcha') !== false ||
                    strpos($response, 'cloudflare') !== false) {
                    $hasCaptcha = true;
                    $result['status'] = 'captcha';
                    $result['message'] = '🚫 CAPTCHA DETECTADO (Cloudflare/ReCAPTCHA)';
                } else {
                    $result['status'] = 'not_shopify';
                    $result['message'] = '❌ Não é Shopify (HTML retornado)';
                }
            } else {
                $result['status'] = 'not_shopify';
                $result['message'] = '❌ Não é Shopify';
            }
        }
    } elseif ($httpCode === 404) {
        $result['status'] = 'not_found';
        $result['message'] = '❌ Site não encontrado (404)';
    } elseif ($httpCode === 503) {
        $result['status'] = 'unavailable';
        $result['message'] = '⚠️ Site indisponível (503)';
    } else {
        $result['status'] = 'error';
        $result['message'] = '⚠️ Erro: ' . ($error ?: 'HTTP ' . $httpCode);
    }
    
    echo json_encode($result);
    exit;
}

if ($action === 'check_all_sites') {
    $file = 'shopify_sites.txt';
    if (!file_exists($file)) {
        echo json_encode([]);
        exit;
    }
    
    $sites = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $results = [];
    
    foreach ($sites as $site) {
        $site = trim($site);
        if (empty($site)) continue;
        
        $url = 'https://' . $site . '/products.json';
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 2);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        $result = ['site' => $site];
        
        if ($response !== false && $httpCode === 200) {
            $json = json_decode($response, true);
            if ($json && isset($json['products'])) {
                $result['status'] = 'shopify';
                $result['message'] = '✅ Shopify';
                $result['products'] = count($json['products']);
            } elseif (strpos($response, 'captcha') !== false || 
                      strpos($response, 'cf-challenge') !== false || 
                      strpos($response, 'recaptcha') !== false ||
                      strpos($response, 'cloudflare') !== false) {
                $result['status'] = 'captcha';
                $result['message'] = '🚫 CAPTCHA';
            } else {
                $result['status'] = 'not_shopify';
                $result['message'] = '❌ Não é Shopify';
            }
        } else {
            $result['status'] = 'error';
            $result['message'] = '⚠️ Erro (' . $httpCode . ')';
        }
        
        $results[] = $result;
    }
    
    echo json_encode($results);
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <title>PORORRA CENTER (SOFT EDITION) - MODO ESCURO</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/css/toastr.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        :root {
            --bg-primary: #f5f7fa;
            --bg-secondary: #ffffff;
            --text-primary: #2d3e50;
            --text-secondary: #5c6f87;
            --accent-soft: #6c5ce7;
            --accent-light: #a29bfe;
            --accent-green: #00b894;
            --accent-red: #d63031;
            --accent-orange: #f39c12;
            --border-soft: #e1e8ed;
            --shadow-soft: 0 10px 30px rgba(0, 0, 0, 0.05);
            --card-radius: 20px;
            --input-bg: #f8fafd;
            --chip-bg: #f8fafd;
            --modal-overlay: rgba(0, 0, 0, 0.3);
            --toast-bg: #ffffff;
            --toast-text: #2d3e50;
        }
        body.dark-mode {
            --bg-primary: #1a1b1e;
            --bg-secondary: #2c2d32;
            --text-primary: #e4e6eb;
            --text-secondary: #b0b3b8;
            --accent-soft: #8b7ef0;
            --accent-light: #9f94f2;
            --accent-green: #2ecc71;
            --accent-red: #e74c3c;
            --accent-orange: #f39c12;
            --border-soft: #3e4045;
            --shadow-soft: 0 10px 30px rgba(0, 0, 0, 0.3);
            --card-radius: 20px;
            --input-bg: #3a3b40;
            --chip-bg: #3a3b40;
            --modal-overlay: rgba(0, 0, 0, 0.7);
            --toast-bg: #2c2d32;
            --toast-text: #e4e6eb;
        }
        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            min-height: 100vh;
            padding: 2rem;
            transition: background-color 0.3s ease, color 0.3s ease;
        }
        .container { max-width: 1400px; margin: 0 auto; }
        .soft-header {
            background: var(--bg-secondary);
            border-radius: var(--card-radius);
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-soft);
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: background-color 0.3s ease;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .logo-area { display: flex; align-items: center; gap: 1rem; }
        .logo-icon {
            background: var(--accent-soft);
            color: white;
            width: 50px;
            height: 50px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
        }
        .logo-text h1 { font-size: 1.8rem; font-weight: 600; color: var(--text-primary); }
        .logo-text p { color: var(--text-secondary); font-size: 0.9rem; }
        .header-actions { display: flex; gap: 1rem; align-items: center; flex-wrap: wrap; }
        .soft-btn {
            background: var(--bg-secondary);
            border: 1px solid var(--border-soft);
            padding: 0.8rem 1.8rem;
            border-radius: 50px;
            font-weight: 600;
            color: var(--text-primary);
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.95rem;
        }
        .soft-btn-primary { background: var(--accent-soft); border-color: var(--accent-soft); color: white; }
        .soft-btn-primary:hover { background: var(--accent-light); transform: translateY(-2px); box-shadow: 0 10px 20px rgba(108, 92, 231, 0.2); }
        .soft-btn-green { background: var(--accent-green); border-color: var(--accent-green); color: white; }
        .soft-btn-green:hover { background: #00cec9; transform: translateY(-2px); box-shadow: 0 10px 20px rgba(0, 184, 148, 0.2); }
        .soft-btn-danger { background: var(--accent-red); border-color: var(--accent-red); color: white; }
        .soft-btn-danger:hover { background: #e74c3c; transform: translateY(-2px); box-shadow: 0 10px 20px rgba(214, 48, 49, 0.2); }
        .soft-btn-warning { background: var(--accent-orange); border-color: var(--accent-orange); color: white; }
        .soft-btn-warning:hover { background: #e67e22; transform: translateY(-2px); box-shadow: 0 10px 20px rgba(243, 156, 18, 0.2); }
        .soft-btn:hover { background: var(--chip-bg); border-color: var(--accent-light); }
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        .stat-card {
            background: var(--bg-secondary);
            border-radius: var(--card-radius);
            padding: 1.8rem;
            box-shadow: var(--shadow-soft);
            border: 1px solid var(--border-soft);
        }
        .stat-card h3 { color: var(--text-secondary); font-size: 0.95rem; font-weight: 400; margin-bottom: 1rem; }
        .stat-number { font-size: 2.5rem; font-weight: 700; color: var(--accent-soft); }
        .main-card {
            background: var(--bg-secondary);
            border-radius: var(--card-radius);
            padding: 2rem;
            box-shadow: var(--shadow-soft);
            border: 1px solid var(--border-soft);
            margin-bottom: 2rem;
        }
        .section-title { font-size: 1.2rem; font-weight: 600; margin-bottom: 1.5rem; color: var(--text-primary); display: flex; align-items: center; gap: 10px; }
        .api-options { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 2rem; }
        .api-chip {
            background: var(--chip-bg);
            border: 1px solid var(--border-soft);
            border-radius: 40px;
            padding: 0.7rem 1.5rem;
            font-weight: 500;
            color: var(--text-secondary);
            cursor: pointer;
            transition: 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .api-chip i { color: var(--accent-soft); }
        .api-chip.selected { background: var(--accent-soft); border-color: var(--accent-soft); color: white; }
        .api-chip.selected i { color: white; }
        .api-chip input { display: none; }
        .thread-selection { margin: 2rem 0; }
        .thread-slider {
            -webkit-appearance: none;
            width: 100%;
            height: 6px;
            background: var(--border-soft);
            border-radius: 10px;
            outline: none;
        }
        .thread-slider::-webkit-slider-thumb {
            -webkit-appearance: none;
            width: 22px;
            height: 22px;
            background: var(--accent-soft);
            border-radius: 50%;
            cursor: pointer;
            box-shadow: 0 2px 10px rgba(108, 92, 231, 0.3);
        }
        .thread-value { text-align: center; font-size: 1.5rem; font-weight: 600; color: var(--accent-soft); margin: 1rem 0; }
        .action-buttons { display: flex; gap: 1rem; flex-wrap: wrap; margin: 2rem 0; }
        .soft-textarea {
            width: 100%;
            background: var(--input-bg);
            border: 1px solid var(--border-soft);
            border-radius: 15px;
            padding: 1.2rem;
            font-family: 'Inter', monospace;
            font-size: 0.95rem;
            resize: vertical;
            color: var(--text-primary);
        }
        .soft-textarea:focus { outline: none; border-color: var(--accent-soft); box-shadow: 0 0 0 3px rgba(108, 92, 231, 0.1); }
        .soft-tabs {
            display: flex;
            gap: 2px;
            background: var(--chip-bg);
            border-radius: 15px 15px 0 0;
            border-bottom: 1px solid var(--border-soft);
            flex-wrap: wrap;
        }
        .soft-tab {
            padding: 1rem 2rem;
            background: transparent;
            border: none;
            color: var(--text-secondary);
            font-weight: 600;
            cursor: pointer;
            font-size: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
            border-bottom: 2px solid transparent;
        }
        .soft-tab.active { color: var(--accent-soft); border-bottom-color: var(--accent-soft); }
        .tab-pane { display: none; padding: 2rem; }
        .tab-pane.active { display: block; }
        .result-console {
            background: var(--input-bg);
            border-radius: 15px;
            padding: 1.2rem;
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid var(--border-soft);
            font-family: 'Inter', monospace;
            font-size: 0.9rem;
            line-height: 1.6;
        }
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: var(--modal-overlay);
            backdrop-filter: blur(5px);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        .modal-content {
            background: var(--bg-secondary);
            border-radius: 30px;
            padding: 2.5rem;
            max-width: 700px;
            width: 95%;
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.1);
        }
        .modal-content h2 { font-size: 1.8rem; font-weight: 600; margin-bottom: 2rem; color: var(--accent-soft); display: flex; align-items: center; gap: 10px; }
        .modal-input-group { margin-bottom: 1.5rem; }
        .modal-input-group label { display: block; margin-bottom: 0.8rem; color: var(--text-secondary); font-weight: 500; }
        .modal-input-group input, .modal-input-group textarea {
            width: 100%;
            padding: 1rem;
            border: 1px solid var(--border-soft);
            border-radius: 15px;
            font-size: 1rem;
            background: var(--input-bg);
            font-family: 'Inter', monospace;
            color: var(--text-primary);
        }
        .modal-input-group input:focus, .modal-input-group textarea:focus { outline: none; border-color: var(--accent-soft); }
        .modal-buttons { display: flex; gap: 1rem; justify-content: flex-end; margin-top: 2rem; flex-wrap: wrap; }
        .status-badge {
            background: var(--input-bg);
            border-left: 4px solid var(--accent-soft);
            padding: 1rem 1.5rem;
            border-radius: 10px;
            margin-top: 1.5rem;
            color: var(--text-secondary);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .proxy-stats { display: flex; gap: 2rem; margin-top: 1rem; }
        .proxy-stat-item { text-align: center; }
        .proxy-stat-value { font-size: 1.8rem; font-weight: 700; color: var(--accent-soft); }
        .proxy-stat-label { font-size: 0.8rem; color: var(--text-secondary); }
        .theme-toggle {
            background: var(--bg-secondary);
            border: 1px solid var(--border-soft);
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            color: var(--text-primary);
            font-size: 1.2rem;
        }
        .theme-toggle:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(108, 92, 231, 0.2); border-color: var(--accent-soft); }
        body.dark-mode .toast { background-color: var(--toast-bg) !important; color: var(--toast-text) !important; }
        body.dark-mode .toast-success { background-color: var(--accent-green) !important; color: white !important; }
        body.dark-mode .toast-error { background-color: var(--accent-red) !important; color: white !important; }
        body.dark-mode .toast-warning { background-color: var(--accent-orange) !important; color: white !important; }
        body.dark-mode .toast-info { background-color: var(--accent-soft) !important; color: white !important; }
        .site-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 12px;
            border-bottom: 1px solid var(--border-soft);
        }
        .site-item .site-name { display: flex; align-items: center; gap: 10px; color: var(--text-primary); }
        .site-item .site-name i { color: var(--accent-soft); }
        .site-item .btn-remove {
            padding: 4px 10px;
            font-size: 0.8rem;
            background: transparent;
            border: none;
            color: var(--accent-red);
            cursor: pointer;
        }
        .site-item .btn-remove:hover { background: var(--input-bg); border-radius: 5px; }
        .site-status { font-size: 0.8rem; padding: 2px 10px; border-radius: 20px; }
        .site-status.shopify { background: var(--accent-green); color: white; }
        .site-status.captcha { background: var(--accent-orange); color: white; }
        .site-status.not_shopify { background: var(--accent-red); color: white; }
        .site-status.error { background: var(--text-secondary); color: white; }
        .site-status.unknown { background: var(--border-soft); color: var(--text-secondary); }
        .modal-sites-list {
            max-height: 200px;
            overflow-y: auto;
            border: 1px solid var(--border-soft);
            border-radius: 10px;
            padding: 5px;
        }
        .modal-sites-list .site-item { padding: 5px 10px; }
        .check-all-btn { margin-left: 10px; }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="soft-header">
            <div class="logo-area">
                <div class="logo-icon"><i class="fas fa-credit-card"></i></div>
                <div class="logo-text">
                    <h1>PORORRA CENTER</h1>
                    <p>sistema de verificação suave</p>
                </div>
            </div>
            <div class="header-actions">
                <div class="theme-toggle" id="themeToggle" onclick="toggleTheme()">
                    <i class="fas fa-moon" id="themeIcon"></i>
                </div>
                <button class="soft-btn" onclick="window.location.href='menu.php'">
                    <i class="fas fa-arrow-left"></i> MENU
                </button>
                <button class="soft-btn soft-btn-primary" onclick="openModal('ccgen')">
                    <i class="fas fa-magic"></i> CC GEN
                </button>
                <button class="soft-btn soft-btn-green" onclick="openModal('proxy')">
                    <i class="fas fa-network-wired"></i> PROXY LIST
                </button>
                <button class="soft-btn soft-btn-warning" onclick="openModal('sites')">
                    <i class="fas fa-globe"></i> GERENCIAR SITES <span id="headerSiteCount" style="background:var(--accent-soft); color:white; padding:2px 10px; border-radius:20px; font-size:0.8rem;">0</span>
                </button>
            </div>
        </div>

        <!-- Dashboard Stats -->
        <div class="dashboard-grid">
            <div class="stat-card">
                <h3><i class="fas fa-check-circle" style="color: #00b894; margin-right: 8px;"></i> APROVADOS</h3>
                <span class="stat-number val-lives">0</span>
            </div>
            <div class="stat-card">
                <h3><i class="fas fa-times-circle" style="color: #d63031; margin-right: 8px;"></i> REPROVADOS</h3>
                <span class="stat-number val-dies">0</span>
            </div>
            <div class="stat-card">
                <h3><i class="fas fa-exclamation-triangle" style="color: #f39c12; margin-right: 8px;"></i> ERROS</h3>
                <span class="stat-number val-errors">0</span>
            </div>
            <div class="stat-card">
                <h3><i class="fas fa-vial" style="color: var(--accent-soft); margin-right: 8px;"></i> TESTADOS</h3>
                <span class="stat-number val-tested">0</span>
            </div>
        </div>

        <!-- Proxy Status -->
        <div class="status-badge" id="proxyStatus">
            <span><i class="fas fa-network-wired" style="color: var(--accent-soft); margin-right: 10px;"></i> PROXIES: <span id="proxyCount">0</span> CARREGADAS</span>
            <span><i class="fas fa-toggle-off" id="proxyToggleIcon" style="color: #d63031;"></i> <span id="proxyToggleText">DESATIVADO</span></span>
        </div>

        <!-- Card principal -->
        <div class="main-card">
            <div class="section-title">
                <i class="fas fa-microchip" style="color: var(--accent-soft);"></i> APIs DISPONÍVEIS (21)
            </div>
            <div class="api-options" id="apiOptions">
                <label class="api-chip"><input type="radio" name="api" value="api1.php" data-name="PAYPAL"><i class="fab fa-paypal"></i> PAYPAL</label>
                <label class="api-chip"><input type="radio" name="api" value="api2.php" data-name="VBV"><i class="fas fa-money-bill-wave"></i> PAGSEGURO VBV</label>
                <label class="api-chip"><input type="radio" name="api" value="api3.php" data-name="0AUTH"><i class="fas fa-credit-card"></i> 0AUTH</label>
                <label class="api-chip"><input type="radio" name="api" value="api4.php" data-name="GETNET"><i class="fas fa-wifi"></i> GETNET-1</label>
                <label class="api-chip"><input type="radio" name="api" value="api5.php" data-name="GETNET"><i class="fas fa-wifi"></i> GETNET-2</label>
                <label class="api-chip"><input type="radio" name="api" value="api6.php" data-name="B3"><i class="fas fa-money-bill-wave"></i> B3 AUTH</label>
                <label class="api-chip"><input type="radio" name="api" value="api7.php" data-name="B3 CHARGE"><i class="fas fa-wifi"></i> B3 CHARGE</label>
                <label class="api-chip"><input type="radio" name="api" value="api7.php" data-name="CC"><i class="fas fa-credit-card"></i> CC</label>
                <label class="api-chip"><input type="radio" name="api" value="api8.php" data-name="SPREEDLY"><i class="fas fa-network-wired"></i> SPREEDLY</label>
                <label class="api-chip"><input type="radio" name="api" value="api9.php" data-name="USEEPAY"><i class="fas fa-cloud"></i> USEEPAY</label>
                <label class="api-chip"><input type="radio" name="api" value="api10.php" data-name="CHARGE"><i class="fas fa-battery-full"></i> CHARGE</label>
                <label class="api-chip"><input type="radio" name="api" value="api11.php" data-name="0.0 DOL"><i class="fab fa-gem"></i> 0.0 DOL</label>
                <label class="api-chip"><input type="radio" name="api" value="api12.php" data-name="PAGSEGURO"><i class="fas fa-money-bill-wave"></i> PAGSEGURO VBV 2</label>
                <label class="api-chip"><input type="radio" name="api" value="api13.php" data-name="STRIPEAUTH"><i class="fas fa-hand-holding-usd"></i> STRIPEAUTH</label>
                <label class="api-chip"><input type="radio" name="api" value="api14.php" data-name="STRIPE ADD"><i class="fas fa-shield-alt"></i> STRIPE ADD</label>
                <label class="api-chip"><input type="radio" name="api" value="api15.php" data-name="GETNET"><i class="fas fa-wifi"></i> GETNET</label>
                <label class="api-chip"><input type="radio" name="api" value="api16.php" data-name="SAFRAPAY"><i class="fas fa-shield-alt"></i> SAFRAPAY</label>
                <label class="api-chip"><input type="radio" name="api" value="api17.php" data-name="PICPAY"><i class="fas fa-mobile-alt"></i> PICPAY</label>
                <label class="api-chip"><input type="radio" name="api" value="api18.php" data-name="BANCO DO BRASIL"><i class="fas fa-university"></i> BANCO DO BRASIL</label>
                <label class="api-chip"><input type="radio" name="api" value="api19.php" data-name="ITAU"><i class="fas fa-building"></i> ITAÚ</label>
                <label class="api-chip"><input type="radio" name="api" value="api20.php" data-name="SANTANDER"><i class="fas fa-landmark"></i> SANTANDER</label>
                <label class="api-chip"><input type="radio" name="api" value="api_shopify.php" data-name="SHOPIFY"><i class="fab fa-shopify"></i> SHOPIFY</label>
            </div>

            <div class="thread-selection">
                <div style="display: flex; justify-content: space-between; margin-bottom: 1rem;">
                    <span><i class="fas fa-pulse" style="color: var(--accent-soft);"></i> THREADS SIMULTÂNEAS</span>
                    <span class="thread-value" id="thread-value">1x</span>
                </div>
                <input type="range" min="1" max="4" value="1" class="thread-slider" id="thread-slider">
            </div>

            <div class="action-buttons">
                <button class="soft-btn soft-btn-primary" id="chk-start" disabled><i class="fas fa-play"></i> INICIAR</button>
                <button class="soft-btn" id="chk-pause" disabled><i class="fas fa-pause"></i> PAUSAR</button>
                <button class="soft-btn" id="chk-stop" disabled><i class="fas fa-stop"></i> PARAR</button>
                <button class="soft-btn" id="chk-clean"><i class="fas fa-trash-alt"></i> LIMPAR</button>
                <button class="soft-btn" id="toggleProxyBtn" onclick="toggleProxy()">
                    <i class="fas fa-toggle-off" id="proxyBtnIcon"></i> ATIVAR PROXY
                </button>
            </div>

            <div class="status-badge" id="estatus">
                <i class="fas fa-hourglass-start" style="color: var(--accent-soft);"></i> AGUARDANDO INICIALIZAÇÃO...
            </div>
        </div>

        <!-- Abas -->
        <div class="main-card">
            <div class="soft-tabs">
                <button class="soft-tab active" data-tab="home"><i class="far fa-credit-card"></i> CARTÕES</button>
                <button class="soft-tab" data-tab="lives"><i class="fas fa-check-circle"></i> APROVADOS <span class="val-lives" style="margin-left: 5px;">0</span></button>
                <button class="soft-tab" data-tab="dies"><i class="fas fa-times-circle"></i> REPROVADOS <span class="val-dies" style="margin-left: 5px;">0</span></button>
                <button class="soft-tab" data-tab="errors"><i class="fas fa-exclamation-triangle"></i> ERROS <span class="val-errors" style="margin-left: 5px;">0</span></button>
            </div>

            <div class="tab-content">
                <div class="tab-pane active" id="chk-home">
                    <textarea id="lista_cartoes" class="soft-textarea" rows="8" placeholder="INSIRA OS CARTÕES NO FORMATO: NÚMERO|MÊS|ANO|CVV"></textarea>
                </div>
                <div class="tab-pane" id="chk-lives">
                    <div style="display: flex; gap:1rem; margin-bottom:1.5rem; flex-wrap: wrap;">
                        <button class="soft-btn" id="copyButton"><i class="fas fa-copy"></i> COPIAR</button>
                        <button class="soft-btn" onclick="apagarValoresLives()"><i class="fas fa-trash-alt"></i> LIMPAR</button>
                    </div>
                    <div id="lives" class="result-console"></div>
                </div>
                <div class="tab-pane" id="chk-dies">
                    <button class="soft-btn" onclick="apagarValoresDies()" style="margin-bottom:1.5rem;"><i class="fas fa-trash-alt"></i> LIMPAR</button>
                    <div id="dies" class="result-console"></div>
                </div>
                <div class="tab-pane" id="chk-errors">
                    <button class="soft-btn" onclick="apagarValoresErrors()" style="margin-bottom:1.5rem;"><i class="fas fa-trash-alt"></i> LIMPAR</button>
                    <div id="errors" class="result-console"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal CC GEN -->
    <div class="modal-overlay" id="ccGenModal">
        <div class="modal-content">
            <h2><i class="fas fa-magic" style="margin-right: 10px;"></i> CC GENERATOR</h2>
            <div class="modal-input-group">
                <label><i class="fas fa-matrix"></i> CARD MATRIX (one per line)</label>
                <textarea id="cardMatrix" class="soft-textarea" rows="4" placeholder="42206196751xxxxx|12|32&#10;37476900203xxxx|01|28&#10;422061967|12|32&#10;Exemplo com Random: 42206196751xxxxx|Random|Random|xxx"></textarea>
            </div>
            <div class="modal-input-group">
                <label><i class="fas fa-hashtag"></i> TOTAL QUANTITY TO GENERATE (SEM LIMITE)</label>
                <input type="number" id="generateQuantity" min="1" value="30">
            </div>
            <div class="modal-buttons">
                <button class="soft-btn" onclick="closeModal('ccgen')">CLOSE</button>
                <button class="soft-btn soft-btn-primary" onclick="generateCards()">GERAR CARTÕES</button>
            </div>
        </div>
    </div>

    <!-- Modal PROXY -->
    <div class="modal-overlay" id="proxyModal">
        <div class="modal-content">
            <h2><i class="fas fa-network-wired" style="margin-right: 10px;"></i> PROXY LIST</h2>
            <div class="modal-input-group">
                <label><i class="fas fa-list"></i> PROXIES (formato: host:port:user:pass)</label>
                <textarea id="proxyList" class="soft-textarea" rows="6" placeholder="192.168.1.100:8080:usuario:senha&#10;10.0.0.50:3128:proxy2:pass2&#10;172.16.0.10:1080:user3:12345"></textarea>
            </div>
            <div class="proxy-stats">
                <div class="proxy-stat-item">
                    <div class="proxy-stat-value" id="proxyModalCount">0</div>
                    <div class="proxy-stat-label">PROXIES</div>
                </div>
                <div class="proxy-stat-item">
                    <div class="proxy-stat-value" id="proxyModalFormat">host:port:user:pass</div>
                    <div class="proxy-stat-label">FORMATO</div>
                </div>
            </div>
            <div class="modal-buttons">
                <button class="soft-btn" onclick="closeModal('proxy')">CANCELAR</button>
                <button class="soft-btn soft-btn-green" onclick="saveProxies()">SALVAR PROXIES</button>
            </div>
        </div>
    </div>

    <!-- Modal GERENCIAR SITES -->
    <div class="modal-overlay" id="sitesModal">
        <div class="modal-content">
            <h2><i class="fas fa-globe" style="margin-right: 10px;"></i> GERENCIAR SITES SHOPIFY</h2>
            
            <div class="modal-input-group">
                <label><i class="fas fa-list"></i> ADICIONAR VÁRIOS SITES (um por linha)</label>
                <textarea id="sitesTextarea" class="soft-textarea" rows="6" placeholder="loja1.myshopify.com&#10;loja2.myshopify.com&#10;loja3.myshopify.com"></textarea>
                <div style="display:flex; gap:0.5rem; margin-top:0.5rem; flex-wrap:wrap;">
                    <button class="soft-btn soft-btn-green" onclick="addMultipleSites()"><i class="fas fa-save"></i> ADICIONAR SITES</button>
                    <button class="soft-btn soft-btn-warning" onclick="checkAllSites()"><i class="fas fa-shield-alt"></i> VERIFICAR TODOS</button>
                    <button class="soft-btn soft-btn-danger" onclick="clearAllSites()"><i class="fas fa-trash-alt"></i> LIMPAR TUDO</button>
                    <button class="soft-btn" onclick="loadSitesModal()"><i class="fas fa-sync"></i> RECARREGAR</button>
                </div>
            </div>

            <div class="modal-input-group">
                <label><i class="fas fa-store"></i> SITES SALVOS <span id="modalSiteCount" style="background:var(--accent-soft); color:white; padding:2px 12px; border-radius:20px; font-size:0.8rem;">0</span></label>
                <div id="modalSitesList" class="modal-sites-list" style="max-height:250px; overflow-y:auto; border:1px solid var(--border-soft); border-radius:10px; padding:5px;">
                    <span style="color: var(--text-secondary);">Nenhum site cadastrado</span>
                </div>
            </div>

            <div class="status-badge" style="margin-top:0.5rem;">
                <span><i class="fas fa-info-circle" style="color: var(--accent-soft);"></i> Os sites só funcionam com a API SHOPIFY</span>
                <span id="siteStatusInfo">Clique em VERIFICAR para testar os sites</span>
            </div>

            <div class="modal-buttons">
                <button class="soft-btn" onclick="closeModal('sites')">FECHAR</button>
            </div>
        </div>
    </div>

    <input type="hidden" value="<?php echo htmlspecialchars($base64Value); ?>" name="token_api" id="token_api">

    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/js/toastr.min.js"></script>
    <script>
        toastr.options = {
            positionClass: 'toast-bottom-right',
            progressBar: true,
            closeButton: true,
            timeOut: 3000,
            extendedTimeOut: 1000,
            showMethod: 'slideDown',
            hideMethod: 'fadeOut',
            showDuration: 300,
            hideDuration: 500,
            backgroundColor: 'var(--bg-secondary)',
            color: 'var(--text-primary)'
        };

        var audio = new Audio('live.mp3');
        var selectedApi = "";
        var threadCount = 1, activeThreads = 0, maxThreads = 1;
        var stopped = true, paused = true;
        var token_api = document.getElementById('token_api').value;
        var total = 0, tested = 0, lives = 0, dies = 0, errors = 0;
        var processingQueue = [];
        var proxies = [];
        var proxyEnabled = false;

        // ===== TEMA =====
        function toggleTheme() {
            var body = document.body;
            var themeIcon = document.getElementById('themeIcon');
            body.classList.toggle('dark-mode');
            if (body.classList.contains('dark-mode')) {
                themeIcon.className = 'fas fa-sun';
                toastr.info('MODO ESCURO ATIVADO 🌙');
                toastr.options.backgroundColor = '#2c2d32';
                toastr.options.color = '#e4e6eb';
            } else {
                themeIcon.className = 'fas fa-moon';
                toastr.info('MODO CLARO ATIVADO ☀️');
                toastr.options.backgroundColor = '#ffffff';
                toastr.options.color = '#2d3e50';
            }
        }

        // ===== MODAIS =====
        function openModal(type) {
            if (type === 'ccgen') {
                document.getElementById('ccGenModal').style.display = 'flex';
            } else if (type === 'proxy') {
                document.getElementById('proxyList').value = proxies.join('\n');
                updateProxyModalCount();
                document.getElementById('proxyModal').style.display = 'flex';
            } else if (type === 'sites') {
                document.getElementById('sitesModal').style.display = 'flex';
                loadSitesModal();
            }
        }
        
        function closeModal(type) {
            if (type === 'ccgen') document.getElementById('ccGenModal').style.display = 'none';
            else if (type === 'proxy') document.getElementById('proxyModal').style.display = 'none';
            else if (type === 'sites') document.getElementById('sitesModal').style.display = 'none';
        }
        
        function updateProxyModalCount() {
            let list = document.getElementById('proxyList').value.trim().split('\n').filter(l => l.trim() !== '');
            document.getElementById('proxyModalCount').innerText = list.length;
        }
        document.getElementById('proxyList')?.addEventListener('input', updateProxyModalCount);

        // ===== PROXY =====
        function saveProxies() {
            let proxyText = document.getElementById('proxyList').value.trim();
            proxies = proxyText.split('\n').filter(l => l.trim() !== '');
            let validProxies = [];
            proxies.forEach(proxy => {
                let parts = proxy.split(':');
                if (parts.length === 4) validProxies.push(proxy);
                else toastr.warning(`Proxy ignorado (formato inválido): ${proxy}`);
            });
            proxies = validProxies;
            document.getElementById('proxyCount').innerText = proxies.length;
            if (proxies.length > 0) toastr.success(`${proxies.length} PROXIES CARREGADAS COM SUCESSO!`);
            else toastr.warning('NENHUMA PROXY VÁLIDA ENCONTRADA');
            closeModal('proxy');
        }

        function toggleProxy() {
            proxyEnabled = !proxyEnabled;
            let toggleIcon = document.getElementById('proxyToggleIcon');
            let toggleText = document.getElementById('proxyToggleText');
            let proxyBtnIcon = document.getElementById('proxyBtnIcon');
            let proxyBtn = document.getElementById('toggleProxyBtn');
            if (proxyEnabled) {
                if (proxies.length === 0) {
                    toastr.warning('NENHUMA PROXY CARREGADA. ADICIONE PROXIES PRIMEIRO.');
                    proxyEnabled = false;
                    return;
                }
                toggleIcon.className = 'fas fa-toggle-on';
                toggleIcon.style.color = '#00b894';
                toggleText.innerText = 'ATIVADO';
                proxyBtnIcon.className = 'fas fa-toggle-on';
                proxyBtn.style.background = 'var(--accent-green)';
                proxyBtn.style.color = 'white';
                toastr.success(`PROXY ATIVADO - ${proxies.length} PROXIES DISPONÍVEIS`);
            } else {
                toggleIcon.className = 'fas fa-toggle-off';
                toggleIcon.style.color = '#d63031';
                toggleText.innerText = 'DESATIVADO';
                proxyBtnIcon.className = 'fas fa-toggle-off';
                proxyBtn.style.background = '';
                proxyBtn.style.color = '';
                toastr.info('PROXY DESATIVADO');
            }
        }

        function getRandomProxy() {
            if (!proxyEnabled || proxies.length === 0) return null;
            return proxies[Math.floor(Math.random() * proxies.length)];
        }

        // ===== CC GEN =====
        function luhnCheck(number) {
            let sum = 0, double = false;
            for (let i = number.length - 1; i >= 0; i--) {
                let digit = parseInt(number.charAt(i));
                if (double) { digit *= 2; if (digit > 9) digit -= 9; }
                sum += digit;
                double = !double;
            }
            return sum % 10 === 0;
        }
        function calculateLuhnDigit(partial) {
            let sum = 0, double = true;
            for (let i = partial.length - 1; i >= 0; i--) {
                let digit = parseInt(partial.charAt(i));
                if (double) { digit *= 2; if (digit > 9) digit -= 9; }
                sum += digit;
                double = !double;
            }
            return ((10 - (sum % 10)) % 10).toString();
        }
        function randomDigit() { return Math.floor(Math.random() * 10).toString(); }
        function fillWithRandomDigits(pattern, targetLength) {
            let result = '';
            for (let char of pattern) {
                if (char.toLowerCase() === 'x') result += randomDigit();
                else result += char;
            }
            while (result.length < targetLength) result += randomDigit();
            if (result.length > targetLength) result = result.slice(0, targetLength);
            return result;
        }
        function shuffleArray(array) {
            for (let i = array.length - 1; i > 0; i--) {
                const j = Math.floor(Math.random() * (i + 1));
                [array[i], array[j]] = [array[j], array[i]];
            }
            return array;
        }
        function generateCards() {
            let matrix = document.getElementById('cardMatrix').value.trim().split('\n').filter(l => l.trim() !== '');
            let quantity = parseInt(document.getElementById('generateQuantity').value);
            if (matrix.length === 0) { toastr.warning('INSIRA PELO MENOS UMA MATRIZ'); return; }
            if (isNaN(quantity) || quantity < 1) quantity = 30;
            toastr.info(`GERANDO ${quantity} CARTÕES... AGUARDE`);
            let generatedCards = [];
            let cardsPerBin = Math.ceil(quantity / matrix.length);
            matrix.forEach(binLine => {
                let parts = binLine.split('|');
                if (parts.length < 3) { toastr.error('FORMATO INVÁLIDO: ' + binLine); return; }
                let cardPattern = parts[0].trim();
                let month = parts[1].trim().toLowerCase();
                let year = parts[2].trim().toLowerCase();
                let cvvPattern = parts.length > 3 ? parts[3].trim() : '';
                let isAmex = cardPattern.startsWith('34') || cardPattern.startsWith('37');
                let targetLength = isAmex ? 15 : 16;
                let cvvLength = isAmex ? 4 : 3;
                for (let i = 0; i < cardsPerBin; i++) {
                    if (generatedCards.length >= quantity) break;
                    let processedNumber = fillWithRandomDigits(cardPattern, targetLength);
                    let numberWithoutLast = processedNumber.slice(0, -1);
                    let checkDigit = calculateLuhnDigit(numberWithoutLast);
                    processedNumber = numberWithoutLast + checkDigit;
                    if (!luhnCheck(processedNumber)) {
                        let lastDigit = parseInt(processedNumber.slice(-1));
                        lastDigit = (lastDigit + 1) % 10;
                        processedNumber = processedNumber.slice(0, -1) + lastDigit;
                    }
                    let cvv = '';
                    if (cvvPattern) {
                        for (let char of cvvPattern) {
                            if (char.toLowerCase() === 'x') cvv += randomDigit();
                            else cvv += char;
                        }
                    } else {
                        for (let j = 0; j < cvvLength; j++) cvv += randomDigit();
                    }
                    let finalMonth = month;
                    if (month === 'random' || month === 'xx') {
                        let months = ['01','02','03','04','05','06','07','08','09','10','11','12'];
                        finalMonth = months[Math.floor(Math.random() * months.length)];
                    } else { finalMonth = month.padStart(2, '0'); }
                    let finalYear = year;
                    if (year === 'random' || year === 'xx' || year === 'yyyy') {
                        let currentYear = new Date().getFullYear();
                        let years = [];
                        for (let y = 0; y < 8; y++) years.push(String(currentYear + y));
                        finalYear = years[Math.floor(Math.random() * years.length)];
                    } else {
                        if (year.length === 2) finalYear = '20' + year;
                    }
                    generatedCards.push(`${processedNumber}|${finalMonth}|${finalYear}|${cvv}`);
                }
            });
            generatedCards = generatedCards.slice(0, quantity);
            generatedCards = shuffleArray(generatedCards);
            document.getElementById('lista_cartoes').value = generatedCards.join('\n');
            closeModal('ccgen');
            toastr.success(`${generatedCards.length} CARTÕES GERADOS COM SUCESSO!`);
            total = generatedCards.length;
            updateStats();
        }

        // ===== SITES (GERENCIAMENTO VIA PHP EMBUTIDO) =====
        function loadSitesModal() {
            $.ajax({
                url: window.location.pathname + '?action=get_sites',
                type: 'GET',
                success: function(data) {
                    try {
                        let sites = JSON.parse(data);
                        displaySitesModal(sites);
                    } catch(e) {
                        let sites = data.split('\n').filter(s => s.trim() !== '');
                        displaySitesModal(sites);
                    }
                },
                error: function() { toastr.error('Erro ao carregar sites'); }
            });
        }

        function displaySitesModal(sites) {
            let container = document.getElementById('modalSitesList');
            let count = document.getElementById('modalSiteCount');
            let headerCount = document.getElementById('headerSiteCount');
            
            if (!sites || sites.length === 0) {
                container.innerHTML = '<span style="color: var(--text-secondary);">Nenhum site cadastrado</span>';
                count.innerText = '0';
                headerCount.innerText = '0';
                return;
            }
            
            let html = '';
            sites.forEach((site) => {
                if (site.trim() === '') return;
                html += `<div class="site-item">
                    <span class="site-name"><i class="fas fa-store"></i> ${site.trim()}</span>
                    <button class="btn-remove" onclick="removeSite('${site.trim()}')"><i class="fas fa-times"></i></button>
                </div>`;
            });
            container.innerHTML = html;
            count.innerText = sites.length;
            headerCount.innerText = sites.length;
        }

        function addMultipleSites() {
            let sitesText = document.getElementById('sitesTextarea').value.trim();
            if (!sitesText) { toastr.warning('Digite pelo menos um site'); return; }
            
            $.ajax({
                url: window.location.pathname + '?action=add_sites',
                type: 'POST',
                data: { sites: sitesText },
                success: function(response) {
                    try {
                        let r = JSON.parse(response);
                        if (r.success) {
                            toastr.success(`${r.added} sites adicionados, ${r.duplicates} duplicados ignorados. Total: ${r.total}`);
                            document.getElementById('sitesTextarea').value = '';
                            loadSitesModal();
                            // Atualiza o header
                            document.getElementById('headerSiteCount').innerText = r.total;
                        } else if (r.error) {
                            toastr.warning(r.error);
                        }
                    } catch(e) {
                        toastr.error('Erro ao processar resposta');
                    }
                },
                error: function() { toastr.error('Erro ao adicionar sites'); }
            });
        }

        function removeSite(site) {
            if (!confirm('Remover site: ' + site + '?')) return;
            $.ajax({
                url: window.location.pathname + '?action=remove_site',
                type: 'POST',
                data: { site: site },
                success: function(response) {
                    toastr.info('Site removido: ' + site);
                    loadSitesModal();
                },
                error: function() { toastr.error('Erro ao remover site'); }
            });
        }

        function clearAllSites() {
            if (!confirm('Remover TODOS os sites?')) return;
            $.ajax({
                url: window.location.pathname + '?action=clear_sites',
                type: 'POST',
                success: function(response) {
                    toastr.info('Todos os sites removidos');
                    loadSitesModal();
                    document.getElementById('headerSiteCount').innerText = '0';
                },
                error: function() { toastr.error('Erro ao limpar sites'); }
            });
        }

        // ===== VERIFICADOR DE SITES =====
        function checkAllSites() {
            toastr.info('VERIFICANDO TODOS OS SITES... AGUARDE');
            
            $.ajax({
                url: window.location.pathname + '?action=check_all_sites',
                type: 'POST',
                success: function(data) {
                    try {
                        let results = JSON.parse(data);
                        if (!results || results.length === 0) {
                            toastr.warning('Nenhum site para verificar');
                            return;
                        }
                        
                        let html = '';
                        let shopifyCount = 0;
                        let captchaCount = 0;
                        let notShopifyCount = 0;
                        let errorCount = 0;
                        
                        results.forEach(result => {
                            let statusClass = result.status;
                            let icon = '';
                            let statusText = result.message;
                            
                            switch(result.status) {
                                case 'shopify':
                                    icon = '✅';
                                    shopifyCount++;
                                    break;
                                case 'captcha':
                                    icon = '🚫';
                                    captchaCount++;
                                    break;
                                case 'not_shopify':
                                    icon = '❌';
                                    notShopifyCount++;
                                    break;
                                default:
                                    icon = '⚠️';
                                    errorCount++;
                            }
                            
                            html += `<div class="site-item">
                                <span class="site-name">
                                    <i class="fas fa-store"></i> 
                                    ${result.site}
                                    <span class="site-status ${statusClass}">${icon} ${statusText}</span>
                                    ${result.products ? ` (${result.products} produtos)` : ''}
                                </span>
                            </div>`;
                        });
                        
                        // Atualiza a lista
                        let container = document.getElementById('modalSitesList');
                        container.innerHTML = html;
                        
                        // Mostra resumo
                        let statusInfo = document.getElementById('siteStatusInfo');
                        statusInfo.innerHTML = `
                            ✅ Shopify: ${shopifyCount} | 
                            🚫 CAPTCHA: ${captchaCount} | 
                            ❌ Não Shopify: ${notShopifyCount} | 
                            ⚠️ Erro: ${errorCount}
                        `;
                        
                        toastr.success(`VERIFICAÇÃO CONCLUÍDA! Shopify: ${shopifyCount}, CAPTCHA: ${captchaCount}, Não Shopify: ${notShopifyCount}`);
                        
                    } catch(e) {
                        toastr.error('Erro ao processar verificação');
                    }
                },
                error: function() { toastr.error('Erro ao verificar sites'); }
            });
        }

        // ===== API CHIPS =====
        document.querySelectorAll('.api-chip').forEach(chip => {
            chip.addEventListener('click', function(e) {
                document.querySelectorAll('.api-chip').forEach(c => c.classList.remove('selected'));
                this.classList.add('selected');
                let radio = this.querySelector('input');
                radio.checked = true;
                selectedApi = radio.value;
                document.getElementById('chk-start').disabled = false;
                toastr.info(`API: ${radio.getAttribute('data-name') || radio.value}`);
            });
        });

        // ===== THREAD SLIDER =====
        let slider = document.getElementById('thread-slider');
        let threadVal = document.getElementById('thread-value');
        slider.oninput = function() {
            threadCount = parseInt(this.value);
            threadVal.innerText = threadCount + 'x';
            maxThreads = threadCount;
        };

        // ===== TABS =====
        document.querySelectorAll('.soft-tab').forEach(tab => {
            tab.addEventListener('click', function() {
                document.querySelectorAll('.soft-tab').forEach(t => t.classList.remove('active'));
                this.classList.add('active');
                document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
                let target = this.getAttribute('data-tab');
                document.getElementById('chk-' + target).classList.add('active');
            });
        });

        // ===== LIMPEZA =====
        window.apagarValoresLives = function() { document.getElementById('lives').innerHTML = ''; toastr.info('APROVADOS LIMPOS'); };
        window.apagarValoresDies = function() { document.getElementById('dies').innerHTML = ''; toastr.info('REPROVADOS LIMPOS'); };
        window.apagarValoresErrors = function() { document.getElementById('errors').innerHTML = ''; toastr.info('ERROS LIMPOS'); };

        function updateStats() {
            document.querySelectorAll('.val-lives').forEach(el => el.innerText = lives);
            document.querySelectorAll('.val-dies').forEach(el => el.innerText = dies);
            document.querySelectorAll('.val-errors').forEach(el => el.innerText = errors);
            document.querySelectorAll('.val-tested').forEach(el => el.innerText = tested);
        }

        // ===== TESTE =====
        function processNextInQueue() {
            if (processingQueue.length > 0 && activeThreads < maxThreads && !stopped && !paused) {
                testarCartao(processingQueue.shift());
            }
        }

        function testarCartao(conteudo) {
            if (stopped || paused) return;
            activeThreads++;
            let requestData = { lista: conteudo, token_api: token_api };
            if (proxyEnabled && proxies.length > 0) {
                let proxy = getRandomProxy();
                if (proxy) {
                    let parts = proxy.split(':');
                    requestData.proxy_host = parts[0];
                    requestData.proxy_port = parts[1];
                    requestData.proxy_user = parts[2];
                    requestData.proxy_pass = parts[3];
                }
            }
            $.ajax({
                url: selectedApi,
                type: 'GET',
                data: requestData,
                timeout: 30000
            }).done(function(response) {
                if (stopped || paused) { activeThreads--; return; }
                tested++;
                try {
                    let json = typeof response === 'string' ? JSON.parse(response) : response;
                    if (json.Site && json.Status === 'false') {
                        if (json.Response === 'Site Not Shopify') {
                            errors++;
                            document.getElementById('estatus').innerHTML = `<i class="fas fa-exclamation-triangle"></i> SITE NÃO É SHOPIFY: ${json.Site}`;
                            toastr.warning(`SITE NÃO É SHOPIFY: ${json.Site}`);
                            document.getElementById('errors').innerHTML += `<span style="color:#f39c12;">⚠️ SITE NÃO É SHOPIFY: ${json.Site}</span><br>`;
                        } else if (json.Response && json.Response.includes('CAPTCHA')) {
                            errors++;
                            document.getElementById('estatus').innerHTML = `<i class="fas fa-shield-alt"></i> CAPTCHA: ${json.Site}`;
                            toastr.warning(`CAPTCHA DETECTADO: ${json.Site}`);
                            document.getElementById('errors').innerHTML += `<span style="color:#e74c3c;">🚫 CAPTCHA: ${json.Site}</span><br>`;
                        } else {
                            errors++;
                            document.getElementById('estatus').innerHTML = `<i class="fas fa-exclamation-triangle"></i> ERRO: ${json.Response}`;
                            toastr.warning(`ERRO: ${json.Response}`);
                            document.getElementById('errors').innerHTML += `<span style="color:#e74c3c;">❌ ${json.Response}${json.Site ? ' - Site: ' + json.Site : ''}</span><br>`;
                        }
                    } else if (json.Status === 'true' || json.Response === 'Thank You' || json.Response === '3D_AUTHENTICATION' || json.Response === '3DS') {
                        lives++;
                        let status = json.Response === 'Thank You' ? '✅ APROVADA' : '🔐 ' + json.Response;
                        document.getElementById('estatus').innerHTML = `<i class="fas fa-check"></i> ${status}: ${conteudo}`;
                        toastr.success(`APROVADA! ${conteudo}`);
                        document.getElementById('lives').innerHTML += `${json.Aprovada || conteudo} - Gateway: ${json.Gateway || 'N/A'} - Price: ${json.Price || 'N/A'}<br>`;
                        audio.play().catch(()=>{});
                    } else if (json.Response && json.Response.includes('Reprovada')) {
                        dies++;
                        document.getElementById('estatus').innerHTML = `<i class="fas fa-times"></i> DIE: ${conteudo}`;
                        toastr.error(`REPROVADA! ${conteudo}`);
                        document.getElementById('dies').innerHTML += `${json.Response}${json.Site ? ' - Site: ' + json.Site : ''}<br>`;
                    } else {
                        errors++;
                        document.getElementById('estatus').innerHTML = `<i class="fas fa-exclamation-triangle"></i> ERRO: ${conteudo}`;
                        toastr.warning('ERRO INESPERADO');
                        document.getElementById('errors').innerHTML += `<span style="color:#e74c3c;">❌ ${JSON.stringify(json)}</span><br>`;
                    }
                } catch(e) {
                    if (response.indexOf("Aprovada") >= 0 || response.indexOf("Thank You") >= 0) {
                        lives++;
                        document.getElementById('estatus').innerHTML = `<i class="fas fa-check"></i> LIVE: ${conteudo}`;
                        toastr.success(`APROVADA! ${conteudo}`);
                        document.getElementById('lives').innerHTML += response + '<br>';
                        audio.play().catch(()=>{});
                    } else if (response.indexOf("Reprovada") >= 0) {
                        dies++;
                        document.getElementById('estatus').innerHTML = `<i class="fas fa-times"></i> DIE: ${conteudo}`;
                        toastr.error(`REPROVADA! ${conteudo}`);
                        document.getElementById('dies').innerHTML += response + '<br>';
                    } else {
                        errors++;
                        document.getElementById('estatus').innerHTML = `<i class="fas fa-exclamation-triangle"></i> ERRO: ${conteudo}`;
                        toastr.warning('ERRO INESPERADO');
                        document.getElementById('errors').innerHTML += response + '<br>';
                    }
                }
                updateStats();
                activeThreads--;
                if (tested >= total && activeThreads === 0) {
                    document.getElementById('estatus').innerHTML = '<i class="fas fa-check"></i> TESTE FINALIZADO';
                    toastr.success('PROCESSO CONCLUÍDO');
                    document.getElementById('chk-start').disabled = false;
                    document.getElementById('chk-clean').disabled = false;
                    document.getElementById('chk-stop').disabled = true;
                    document.getElementById('chk-pause').disabled = true;
                    stopped = true;
                } else processNextInQueue();
            }).fail(function(jqXHR, textStatus, errorThrown) {
                errors++;
                updateStats();
                toastr.error('FALHA NA REQUISIÇÃO: ' + textStatus);
                document.getElementById('errors').innerHTML += `<span style="color:#e74c3c;">❌ ERRO DE CONEXÃO: ${conteudo}</span><br>`;
                activeThreads--;
                processNextInQueue();
            });
        }

        function iniciarTeste() {
            let lista = document.getElementById('lista_cartoes').value.trim().split('\n').filter(l => l.trim() !== '');
            if (!lista.length) { toastr.warning('INSIRA CARTÕES'); return; }
            
            // Verifica se tem sites para API Shopify
            if (selectedApi === 'api_shopify.php') {
                // Verifica via AJAX quantos sites tem
                $.ajax({
                    url: window.location.pathname + '?action=get_sites',
                    type: 'GET',
                    async: false,
                    success: function(data) {
                        let sites = [];
                        try { sites = JSON.parse(data); } catch(e) { sites = data.split('\n').filter(s => s.trim() !== ''); }
                        if (!sites || sites.length === 0) {
                            toastr.warning('API SHOPIFY REQUER SITES. ADICIONE SITES NO BOTÃO "GERENCIAR SITES"');
                            return;
                        }
                    }
                });
            }
            
            total = lista.length;
            stopped = false; paused = false;
            tested = lives = dies = errors = 0;
            activeThreads = 0;
            updateStats();
            processingQueue = [...lista];
            document.getElementById('estatus').innerHTML = '<i class="fas fa-cog fa-spin"></i> CHECKER INICIADO...';
            document.getElementById('chk-start').disabled = true;
            document.getElementById('chk-clean').disabled = true;
            document.getElementById('chk-stop').disabled = false;
            document.getElementById('chk-pause').disabled = false;
            toastr.success(`INICIANDO TESTE COM ${total} CARTÕES`);
            for (let i = 0; i < maxThreads; i++) processNextInQueue();
        }

        // ===== EVENT LISTENERS =====
        document.getElementById('chk-start').addEventListener('click', iniciarTeste);
        document.getElementById('chk-pause').addEventListener('click', function() {
            paused = true;
            document.getElementById('chk-start').disabled = false;
            document.getElementById('chk-pause').disabled = true;
            toastr.info('CHECKER PAUSADO');
            document.getElementById('estatus').innerHTML = '<i class="fas fa-pause"></i> PAUSADO';
        });
        document.getElementById('chk-stop').addEventListener('click', function() {
            stopped = true;
            document.getElementById('chk-start').disabled = false;
            document.getElementById('chk-clean').disabled = false;
            document.getElementById('chk-stop').disabled = true;
            document.getElementById('chk-pause').disabled = true;
            toastr.info('CHECKER PARADO');
            document.getElementById('estatus').innerHTML = '<i class="fas fa-stop"></i> INTERROMPIDO';
        });
        document.getElementById('chk-clean').addEventListener('click', function() {
            tested = lives = dies = errors = total = 0;
            updateStats();
            document.getElementById('lista_cartoes').value = '';
            document.getElementById('lives').innerHTML = '';
            document.getElementById('dies').innerHTML = '';
            document.getElementById('errors').innerHTML = '';
            toastr.info('DADOS LIMPOS');
            document.getElementById('estatus').innerHTML = '<i class="fas fa-hourglass-start"></i> AGUARDANDO...';
        });
        document.getElementById('copyButton').addEventListener('click', function() {
            let text = document.getElementById('lives').innerText;
            navigator.clipboard.writeText(text).then(() => toastr.success('APROVADOS COPIADOS!'))
                .catch(() => toastr.error('ERRO AO COPIAR'));
        });

        // Fecha modal clicando fora
        window.onclick = function(event) {
            if (event.target === document.getElementById('ccGenModal')) closeModal('ccgen');
            if (event.target === document.getElementById('proxyModal')) closeModal('proxy');
            if (event.target === document.getElementById('sitesModal')) closeModal('sites');
        }

        // Carrega contagem de sites ao iniciar
        $(document).ready(function() {
            $.ajax({
                url: window.location.pathname + '?action=get_sites',
                type: 'GET',
                success: function(data) {
                    try {
                        let sites = JSON.parse(data);
                        document.getElementById('headerSiteCount').innerText = sites.length;
                    } catch(e) {
                        let sites = data.split('\n').filter(s => s.trim() !== '');
                        document.getElementById('headerSiteCount').innerText = sites.length;
                    }
                }
            });
        });
    </script>
</body>
</html>