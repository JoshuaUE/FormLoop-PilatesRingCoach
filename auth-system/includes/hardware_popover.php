<?php
/** "Hardware details": component names stay out of the main UI, one tap away. Include once per page. */
?>
<button class="btn btn-ghost btn-sm hw-btn" type="button" popovertarget="hw-popover">
    <?= icon('info', 'icon-sm') ?> Hardware details
</button>
<div class="hw-popover" id="hw-popover" popover>
    <h3>Inside your ring</h3>
    <dl class="hw-list">
        <dt>Touch</dt><dd>Touch sensor on GPIO 12</dd>
        <dt>Compression</dt><dd>HC-SR04 ultrasonic distance sensor</dd>
        <dt>Tilt</dt><dd>MPU-6050 motion sensor (I²C 0x68)</dd>
        <dt>Buzz</dt><dd>Coin vibration motor</dd>
        <dt>Controller</dt><dd>ESP32-CAM over local Wi-Fi</dd>
    </dl>
    <button class="btn btn-outline btn-sm" type="button" popovertarget="hw-popover" popovertargetaction="hide">Close</button>
</div>
