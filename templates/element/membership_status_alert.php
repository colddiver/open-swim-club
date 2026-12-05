<?php
    if (!empty($currentSeason)) {
        if ($currentRegistrationSeason->id > $currentSeason->id) $seasonText = __('next');
        else $seasonText = __('current');
?>

    <?php if (empty($user) && !empty($currentRegistrationSeason->id)) { //message for guests ?>
        <div class="alert alert-info">
            <p><?php
                echo __('Join us: ');
                $link_title = __('Register for season {0}', $currentRegistrationSeason->name);
                echo $this->Html->link($link_title, array('controller' => 'memberships', 'action' => 'join', $currentRegistrationSeason->id));
            ?></p>
        </div>
    <?php } ?>

    <?php if (!empty($user)) { //messages for logged in users

        //Users has no membership and registration is open
        if (!$user->current_membership && !empty($currentRegistrationSeason->id)) { ?>
            <div class="alert alert-danger">
                <p><strong><?= __('You are not registered for the {0} season!', $seasonText) ?></strong></p>
                <p><?= __('You can register {0}.', $this->Html->link(__('here'), ['controller' => 'memberships', 'action' => 'join', $currentRegistrationSeason->id])) ?></p>
            </div>
        <?php }

        // Users has register but registration is not complete
        if ($user->current_membership && !$user->current_membership->is_valid) { ?>
            <div class="alert alert-warning">
                <?php if (!$user->current_membership->is_paid) { ?>
                    <p><strong><?= __('You have registered for our {0} season but your registration is incomplete!', $seasonText) ?></strong></p>
                    <p><?= __('You need to pay your registration fee. Payment instructions are available {0}.', $this->Html->link(__('here'), ['controller' => 'memberships', 'action' => 'join', $currentRegistrationSeason->id])) ?></p>
                <?php } ?>

                <?php if (!$user->current_membership->is_registered_with_governing_body) { ?>

                    <p><?= __('You have registered for our {0} season but your registration has not fully been processed yet. You can come to our practices but you will not be able to compete in swim meets until Swimming Canada has processed your registration.', $seasonText) ?>
                    <?php if ($this->request->getParam('controller') != 'Users') {?>
                        <?= ' '.__('Click {0} to to see more details', $this->Html->link(__('here'), ['controller' => 'users', 'action' => 'view', $user->id])) ?>
                        </p>
                    <?php }?>
                <?php } ?>
            </div>
        <?php } ?>
    <?php }?>
<?php } ?>
