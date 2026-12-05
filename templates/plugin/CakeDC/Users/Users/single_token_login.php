<?php
/**
 * Copyright 2010 - 2026, Cake Development Corporation (https://www.cakedc.com)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright 2010 - 2026, Cake Development Corporation (https://www.cakedc.com)
 * @license MIT License (http://www.opensource.org/licenses/mit-license.php)
 */
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white text-center py-3">
                <h4 class="mb-0"><?= __('Enter Your One-Time Login Token') ?></h4>
            </div>
            <div class="card-body">
                <?php if (isset($remainingTime) && $remainingTime > 0): ?>
                    <div id="timer" class="alert alert-warning">
                        <?= __d('cake_d_c/users', 'Please wait <span id="remaining-time">{0}}</span>. We will send you a new token soon.', h($remainingTime)) ?>
                    </div>
                <?php endif; ?>

                <?= $this->Form->create(null, ['url' => ['action' => 'singleTokenLogin']]) ?>

                <div class="d-flex gap-2 justify-content-center mb-3">
                    <?php for ($i = 0; $i < 6; $i++): ?>
                        <?= $this->Form->text("token[$i]", [
                            'label' => false,
                            'maxlength' => 1,
                            'class' => 'form-control text-center fw-bold fs-4',
                            'style' => 'width: 3rem;',
                            'autocomplete' => 'off',
                            'required' => true,
                            'pattern' => '[0-9]*',
                            'inputmode' => 'numeric',
                            'onkeyup' => "moveToNext(this, event)",
                            'oninput' => "this.value = this.value.replace(/[^0-9]/g, '')",
                        ]) ?>
                    <?php endfor; ?>
                </div>

                <div class="d-flex justify-content-center mb-3">
                    <?= $this->Html->link(
                        __('Request new token'),
                        ['action' => 'requestLoginLink'],
                        ['class' => 'btn btn-outline-secondary']
                    ) ?>
                </div>

                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>

<?php if (isset($remainingTime) && $remainingTime > 0): ?>
    <script>
        let remainingTime = <?= h($remainingTime) ?>;
        const countdownElement = document.getElementById('remaining-time');
        const inputFields = document.querySelectorAll('input, button');

        inputFields.forEach(input => {
            input.disabled = true;
        });

        const countdown = setInterval(() => {
            if (remainingTime > 0) {
                countdownElement.textContent = remainingTime;
                remainingTime--;
            } else {
                clearInterval(countdown);
                countdownElement.textContent = '0';
                inputFields.forEach(input => {
                    input.disabled = false;
                });
                document.getElementById('timer').remove();
                const firstInput = document.querySelector('#token-0');
                if (firstInput) {
                    firstInput.focus();
                }
            }
        }, 1000);
    </script>
<?php endif; ?>
<script>
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert-dismissible');
        alerts.forEach(alert => {
            alert.remove();
        });
    }, 10000);
</script>
<?= $this->Html->script('CakeDC/Users.singleTokenLogin', ['block' => 'script']) ?>
