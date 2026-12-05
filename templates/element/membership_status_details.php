<?php if (!$membership['Membership']['isComplete']) { ?>
	<div class="alert alert-danger">
		<h3><?php echo __('Your membership is incomplete!')?></h3>
		<p><?php echo __('Your membership will be complete once:')?></p>
		<ul>
			<?php if (!$membership['Membership']['isPaid']) { ?><li><?php echo __('Your membership payment is received (see payment options below)')?></li><?php } ?>
			<?php if (!$membership['Membership']['isRegisteredWithGoverningBody']) { ?><li><?php echo __('You have been registered with Swimming Canada (SNC)')?></li><?php } ?>
			<?php if (!$membership['Membership']['isComplete'] && $membership['Membership']['isPaid'] && $membership['Membership']['isRegisteredWithGoverningBody']) { ?><li><?php echo __('The Club administrator resolves issues with your membership and marks it as complete.')?></li><?php } ?>
		</ul>
	</div>
	<?php if (!$membership['Membership']['isPaid']) { ?>
		<h2><?php echo __('Payment Options')?></h2>
		<div class="alert alert-warning">
			<p><?php echo __('Please note that we do not accept cash or cheques for membership payments!')?></p>
		</div>

		<h3><?php echo __('Credit Card Payment')?></h3>
		<p><?php echo __('You can pay your membership online using any major credit card through PayPal. To pay online, simply click the "Pay Now" button below. Once you click this button, you will be redirected to the PayPal payment page where you can proceed with your payment.')?></p>
		<?php
		echo $this->Paypal->button(__('Pay Now'), array(
			//'test' => true,
				'amount' => $membership['Membership']['cost'], //$totalfee,
				'item_name' => __('Membership for %s for season %s',AuthComponent::user('name'), $membership['Season']['name']),
				'item_number' => 'MEMBERSHIP-'.$membership['Season']['name'],
				'quantity' => 1,
				'return' => $this->Html->url(array('controller' => 'memberships', 'action' => 'payment_submitted'), true),
				'lc' => $lang.'_CA',
				'custom' => json_encode(array('user_id' => AuthComponent::user('id'), 'membership_id' => $membership['Membership']['id'])),
		));
		?>
	<?php } ?>
	<?php ?>
	<?php if (!$membership['Membership']['isRegisteredWithGoverningBody']) { ?>
		<h2><?php echo __('Swimming Canada (SNC) Registration')?></h2>
		<p><?php echo __('Once we receive your payment, we will register you with Swimming/Natation Canada (SNC) and mark your registration as "complete". This mandatory registration will enable you to compete in sanctioned Masters swim meets should you wish to do so.')?></p>
	<?php } ?>
	<?php if (!$membership['Membership']['isComplete'] && $membership['Membership']['isPaid'] && $membership['Membership']['isRegisteredWithGoverningBody']) { ?>
		<h2><?php echo __('Why is my membership still not marked as complete?!?')?></h2>
		<p><?php echo __('Usually, memberships are marked as "complete" once payment is received and once you have been registered with Swimming/Natation Canada (SNC). If your membership is still marked as incomplete, it could be because:')?></p>
		<ul>
			<li><?php echo __('The Club administrator forgot to mark it as complete (it happens!)')?></li>
			<li><?php echo __('There are some inconsistencies in your membership that will need to be resolved.')?></li>
		</ul>
		<p><?php echo __('In all cases, if you have paid your membership and have been registered with SNC and are still showing an "incomplete" membership, please contact one of the Club Executive so that we can resolve any outstanding issue with your membership quickly.')?></p>
	<?php } ?>
<?php } else { ?>
	<div class="alert alert-success"><p><?php echo __('Your membership is complete!')?></p></div>
<?php } ?>
