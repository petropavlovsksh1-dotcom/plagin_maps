<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$label   = get_option( 'wpmr_school_label', WPMR_DEFAULT_LABEL );
$address = get_option( 'wpmr_school_address', WPMR_DEFAULT_ADDRESS );
$isAdmin = current_user_can( 'manage_options' );
$adminUrl = admin_url( 'options-general.php?page=wpmr-settings' );
?>
<div id="app" class="wpmr-app">
    <div id="panel">
        <h2>Маршрут</h2>

        <div class="field-group">
            <label for="from-search">Откуда (адрес):</label>
            <div class="search-row">
                <input type="text" id="from-search" placeholder="Введите адрес или кликните на карту" autocomplete="off">
                <button id="from-search-btn" type="button" title="Найти">&#128269;</button>
            </div>
            <button type="button" class="quick-address-btn" data-target="from" data-address="<?= esc_attr( $address ) ?>">
                <?= esc_html( $label ) ?>
            </button>
            <div id="from-results" class="search-results"></div>
            <div class="coord-display" id="from-coord">Точка не выбрана</div>
        </div>

        <div class="field-group">
            <label for="to-search">Куда (адрес):</label>
            <div class="search-row">
                <input type="text" id="to-search" placeholder="Введите адрес или кликните на карту" autocomplete="off">
                <button id="to-search-btn" type="button" title="Найти">&#128269;</button>
            </div>
            <button type="button" class="quick-address-btn" data-target="to" data-address="<?= esc_attr( $address ) ?>">
                <?= esc_html( $label ) ?>
            </button>
            <div id="to-results" class="search-results"></div>
            <div class="coord-display" id="to-coord">Точка не выбрана</div>
        </div>

        <div class="mode-selector">
            <label><input type="radio" name="pick-mode" value="from" checked> Выбор: Откуда</label>
            <label><input type="radio" name="pick-mode" value="to"> Выбор: Куда</label>
        </div>

        <div class="route-profile-selector">
            <label><input type="radio" name="route-profile" value="driving" checked> 🚗 Авто</label>
            <label><input type="radio" name="route-profile" value="foot"> 🚶 Пешком</label>
        </div>

        <button id="build-route" type="button" disabled>Построить маршрут</button>

        <div id="route-info" class="hidden">
            <h3>Информация о маршруте</h3>
            <p><strong>Расстояние:</strong> <span id="distance">&mdash;</span></p>
            <p><strong>Время в пути:</strong> <span id="duration">&mdash;</span></p>
        </div>

        <div class="qr-section">
            <h3>📍 <?= esc_html( $label ) ?></h3>
            <p class="qr-address"><?= esc_html( $address ) ?></p>
            <div id="school-qr" class="qr-box"></div>
            <p class="qr-hint">Отсканируйте QR-код → Google Maps покажет местоположение</p>
        </div>

        <button type="button" id="navigate-to-school" class="navigate-btn">
            🧭 Я здесь → <?= esc_html( $label ) ?> (Google Maps)
        </button>

        <?php if ( $isAdmin ): ?>
            <p class="admin-link">
                <a href="<?= esc_url( $adminUrl ) ?>" target="_blank">⚙️ Настройки адреса</a>
            </p>
        <?php endif; ?>

        <p class="hint">Кликните на карту, чтобы установить выбранную точку (Откуда/Куда). Зона ограничена городом.</p>
    </div>

    <div id="map"></div>
</div>