<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 */
$user = $user ?? (isset($tableAlias) ? ${$tableAlias} : null);
$currentUser = $this->request->getAttribute('identity');
$isAdminOrExec = $currentUser && ($currentUser->get('group_id') == 1 || ($currentUser->get('IsExecutive') ?? false));

$imgUrl   = $user->photo_url;
$imgTitle = __('Photo of {0}', h(trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''))));
?>
<div class="container col-md-12">
    <div class="row">
        <!-- ===== LEFT SIDEBAR ===== -->
        <div class="col-md-3" style="margin-top: 40px">
            <div class="card">
                <div class="card-header d-flex align-items-center">
                    <span><?= __('My Profile') ?></span>
                    <?= $this->Html->link(__('Edit'), ['action' => 'updateAccount'], ['class' => 'btn btn-primary btn-sm ms-auto']) ?>
                </div>
                <div class="card-body">
                    <p class="text-center">
                        <?php if ($imgUrl): ?>
                            <a href="<?= h($imgUrl) ?>" target="_blank" title="<?= $imgTitle ?>">
                                <?= $this->Html->image($imgUrl, [
                                    'class' => 'img-thumbnail rounded-circle',
                                    'style' => 'max-width:200px;max-height:200px;',
                                    'alt'   => $imgTitle,
                                ]) ?>
                            </a>
                        <?php else: ?>
                            <i class="bi bi-person-circle" style="font-size:100px;color:#ccc;" aria-hidden="true"></i><br>
                            <span class="small text-muted"><?= __('Photo Unavailable') ?></span>
                        <?php endif; ?>
                    </p>

                    <p><strong><?= __('Contact Info') ?></strong></p>
                    <ul class="list-unstyled">
                        <li><?= __('Email: {0}', $this->Html->link(h($user->email), 'mailto:' . $user->email, ['escape' => false])) ?></li>
                        <li><?= __('Address: {0}', $user->address_line ? hd($user->address_line) : '—') ?></li>
                        <li><?= __('Phone: {0}', h($user->phone ?? '')) ?></li>
                    </ul>

                    <p><strong><?= __('Swimmer Info') ?></strong></p>
                    <ul class="list-unstyled">
                        <li><?= __('Gender: {0}', h($user->swim_gender->name ?? $user->swim_gender_id ?? '')) ?></li>
                        <li><?= __('Date of Birth: {0}', h($user->date_of_birth)) ?></li>
                        <li><?= __('Age: {0}', h($user->age ?? '')) ?></li>
                        <li><?= __('Category: {0}', h(($user->swim_gender_id ?? '') . ($user->ageGroup ?? ''))) ?></li>
                    </ul>

                    <?php if ($isAdminOrExec && !empty($user->group)): ?>
                        <p><strong><?= __('Role:') ?></strong>
                            <?= $this->Html->link(h($user->group->name), ['escape' => false, 'controller' => 'groups', 'action' => 'view', $user->group->id]) ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ===== MAIN CONTENT ===== -->
        <div class="col-md-9">
            <h1 id="wb-cont" property="name">
                <?= __('User: {0}', h(trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')))) ?>
                <?php if ($isAdminOrExec): ?>
                    <span class="pull-right">
                        <?= $this->Form->postLink(__('Delete'), ['action' => 'delete', $user->id], ['confirm' => __('Are you sure you want to delete # {0}?', $user->id), 'class' => 'btn btn-xs btn-danger']) ?>
                        <?= $this->Html->link(__('Edit'), ['action' => 'edit', $user->id], ['class' => 'btn btn-xs btn-warning']) ?>
                    </span>
                <?php endif; ?>
            </h1>

            <?= $this->element('membership_status_alert', ['user' => $user]) ?>

            <?php
            if (!empty($user->memberships)):
                $membershipsFields = [
                    'season_name'              => ['label' => __('Season')],
                    'cost'                     => ['label' => __('Cost'), 'fieldOptions' => ['type' => 'currency']],
                    'is_waiver_accepted'       => ['label' => __('Waiver')],
                    'is_paid'                  => ['label' => __('Paid')],
                    // The body's own name where the club has one: a column headed "Governing
                    // Body" over a Yes/No says less than "Swimming New Brunswick" does. FB-0026.
                    'is_registered_with_governing_body' => [
                        'label' => \App\Service\GoverningBodyName::forClub() ?: __('Governing Body'),
                    ],
                    'is_complete'              => ['label' => __('Complete')],
                ];
                echo $this->List->relatedPanel('SeasonMemberships', $membershipsFields, $user->memberships, ['title' => __('My Memberships'), 'paginator' => false, 'id' => $user->id]);
            endif;

            if (!empty($user->committee_members)):
                $committeeMembersFields = [
                    'season_name'    => ['label' => __('Season')],
                    'committee_name' => ['label' => __('Committee')],
                    'is_chair'       => ['label' => __('Committee Chair')],
                ];
                echo $this->List->relatedPanel('Committee Members', $committeeMembersFields, $user->committee_members, ['title' => __('My Participation in Club Committees'), 'paginator' => false, 'id' => $user->id]);
            endif;

            if (!empty($user->award_recipients)):
                $awardRecipientsFields = [
                    'season_name' => ['label' => __('Season')],
                    'award_name'  => ['label' => __('Award')],
                ];
                echo $this->List->relatedPanel('Award Recipients', $awardRecipientsFields, $user->award_recipients, ['title' => __('My Awards'), 'paginator' => false, 'id' => $user->id]);
            endif;

            if (!empty($user->coaches)):
                $coachesFields = [
                    'season_name'                     => ['label' => __('Season')],
                    'fee'                             => ['label' => __('My Fee'), 'fieldOptions' => ['type' => 'currency']],
                    'is_swimmer_registration_paid'    => ['label' => __('Swimmer Registration Paid')],
                    'is_coach_registration_paid'      => ['label' => __('SNC Registration Provided')],
                    'is_place_pass_provided'       => ['label' => __('Place Pass Provided')],
                    'is_club_membership_waived'       => ['label' => __('Club Membership Provided')],
                ];
                echo $this->List->relatedPanel('ClubCoaches', $coachesFields, $user->coaches, ['title' => __('Seasons I Coached'), 'paginator' => false, 'id' => $user->id]);
            endif;

            if (!empty($user->club_executives)):
                $clubExecutivesFields = [
                    'season_name'   => ['label' => __('Season')],
                    'club_role_name' => ['label' => __('Club Role')],
                ];
                echo $this->List->relatedPanel('Club Executives', $clubExecutivesFields, $user->club_executives, ['title' => __('My Roles With the Club Executive'), 'paginator' => false, 'id' => $user->id]);
            endif;

            if (!empty($user->event_participants)):
                $eventParticipantsFields = [
                    'event_name'                  => ['label' => __('Event')],
                    'is_needing_transportation'   => ['label' => __('Needed a Ride')],
                    'is_providing_transportation' => ['label' => __('Provided a Ride')],
                ];
                echo $this->List->relatedPanel('Event Participants', $eventParticipantsFields, $user->event_participants, ['title' => __('My Participation to Club Events'), 'paginator' => false, 'id' => $user->id]);
            endif;

            if (!empty($user->sales)):
                $salesFields = [
                    'club_merchandise_name' => ['label' => __('Club Merchandise')],
                    'season_name'           => ['label' => __('Season')],
                    'quantity'              => ['label' => __('Quantity')],
                    'cost'                  => ['label' => __('Cost'), 'fieldOptions' => ['type' => 'currency']],
                    'is_paid'               => ['label' => __('Paid')],
                    'is_delivered'          => ['label' => __('Delivered')],
                    'is_complete'           => ['label' => __('Complete')],
                ];
                echo $this->List->relatedPanel('StoreOrders', $salesFields, $user->sales, ['title' => __('My Purchases'), 'paginator' => false, 'id' => $user->id]);
            endif;

            if (!empty($user->club_assets)):
                $clubAssetsFields = [
                    'photo_url'          => ['label' => __('Photo')],
                    'name'               => ['label' => __('Name')],
                    'quantity'           => ['label' => __('Quantity')],
                    'unit_purchase_price' => ['label' => __('Purchase Price'), 'fieldOptions' => ['type' => 'currency']],
                    'purchase_date'      => ['label' => __('Purchase Date')],
                ];
                echo $this->List->relatedPanel('Club Assets', $clubAssetsFields, $user->club_assets, ['title' => __('Club Assets in my Custody'), 'paginator' => false, 'id' => $user->id]);
            endif;
            ?>
        </div>
    </div>
</div>
