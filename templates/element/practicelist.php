<table class="table table-condensed">
	<tr>
		<?php if ($this->request->controller == 'seasons') {?>
			<th class="text-center">#</th>
		<?php } ?>
		<th><?php echo __('Date'); ?></th>
		<th><?php echo __('Time'); ?></th>
		<?php if ($this->request->controller != 'seasons') {?>
			<th><?php echo __('Place'); ?></th>
		<?php } ?>
		<th><?php echo __('Attendance'); ?></th>
		<th><?php echo __('Distance'); ?></th>
		<?php if ($this->request->controller != 'seasons') {?>
			<th><?php echo __('ClubCoaches'); ?></th>
		<?php } ?>
	</tr>
	<?php 
		$i = 1;
		foreach ($practices as $practice):
		if (isset($practice['Practice'])) $practice = $practice['Practice'];
	?>
	<tr class="align-center" <?php if ($practice['isNotRegularDateTime'] == '1' || $practice['isCancelled'] == '1') echo 'style="color: red; background-color:rgb(251, 235, 235)"'; ?>>
			<?php if ($this->request->controller == 'seasons') {?>
				<td class="text-center"><?php echo $i; $i++ ?></th>
			<?php } ?>
		<td>
			<?php
				$practice_name = date('Y M d (D)', strtotime($practice['date']));
				if ($practice['isCancelled'] == '1') echo '<del>';
				if (AuthComponent::user('group_id') == '1') {
					echo $this->Html->link($practice_name, array('controller' => 'practices', 'action' => 'edit', $practice['id']));
				} else {
					echo $this->Html->link($practice_name, array('controller' => 'practices', 'action' => 'view', $practice['id']));
				}
				if ($practice['isCancelled'] == '1') echo '</del>';
			?>
		</td>
		<td>
			<?php
				if ($practice['isCancelled'] == '1') echo '<del>';
				echo h($practice['start_time']);
				echo " - ";
				echo h($practice['end_time']);
				if ($practice['isNotRegularDateTime'] == '1') echo ' ['. __('modified').']';
				if ($practice['isCancelled'] == '1') echo '</del>';
				if ($practice['isCancelled'] == '1') echo ' ['. __('cancelled').']';
			?>
		</td>
		<?php if ($this->request->controller != 'seasons') {?>
		<td>
			<?php
				if ($practice['isCancelled'] == '1') echo '<del>';
				echo $this->Html->link($practice['place_name'], array('controller' => 'places', 'action' => 'view', $practice['place_id']));
				if ($practice['isCancelled'] == '1') echo '</del>';
			?>
		</td>
		<?php } ?>
		<td>
			<?php
				if ($practice['isCancelled'] == '1') echo '<del>';
				echo h($practice['attendance']);
				if ($practice['isCancelled'] == '1') echo '</del>';
			?>
		</td>
		<td>
			<?php
				if ($practice['isCancelled'] == '1') echo '<del>';
				echo h($practice['distance']);
				if ($practice['isCancelled'] == '1') echo '</del>';
			?>
		</td>
		<?php if ($this->request->controller != 'seasons') {?>
		<td>
			<?php
				if ($practice['isCancelled'] == '1') echo '<del>';
				echo $practice['coaches'];
				if ($practice['isCancelled'] == '1') echo '</del>';
			?>
		</td>
		<?php } ?>
	</tr>
	<?php endforeach; ?>
</table>