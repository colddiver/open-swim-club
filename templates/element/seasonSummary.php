<?php 
/**
 * Required variables:
 * $seasonSummary (the season we are displaying - must include linked models such as places)
 */

?>

<div class="col-md-4">
	<div class="panel panel-primary">
		<div class="panel-heading"><?php echo __('Season:') .' '. $seasonSummary['Season']['name'] ?></div>
		
		<div class="panel-body">
			<p><strong><?php echo __('Dates'); ?></strong></p>
			<table class="table table-condensed">
				<tr>
					<td><?php echo __('Start Date:') ?></td>
					<td class="text-right"><?php echo $seasonSummary['Season']['start_date'] ?></td>
				</tr>
				<tr>
					<td><?php echo __('End Date:') ?></td>
					<td class="text-right"><?php echo $seasonSummary['Season']['end_date'] ?></td>
				</tr>
			</table>
			
			<p><strong><?php echo __('Place'); ?></strong></p>
			<ul class="list-unstyled">
				<?php foreach ($seasonSummary['Place'] as $place): ?>
					<li><?php echo $this->Html->link($place['Place']['name_'.$lang], $place['Place']['url_'.$lang])?></li>
				<?php endforeach;?>
			</ul>
			
			<p><strong><?php echo __('Practice Schedule'); ?></strong></p>
			<table class="table table-condensed">
				<?php foreach ($seasonSummary['practiceDateTimes'] as $practiceDateTime): ?>
					<tr>
						<td><?php echo mb_substr($practiceDateTime['0']['day'], 0, 3).', '.$practiceDateTime['practices']['start_time'].' - '.$practiceDateTime['practices']['end_time'] ?></td>
						<td class="text-right"><?php echo $practiceDateTime['0']['count'] ?></td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<td class="text-right"><?php echo __('Total:') ?></td>
					<td class="text-right"><?php echo $seasonSummary['Season']['total_practice_count'] ?></td>
				</tr>
			</table>
			
			<p><strong><?php echo __('Club Executives & Coaches'); ?></strong></p>
			<table class="table table-condensed">
				<?php foreach ($seasonSummary['ClubExecutive'] as $clubExecutive): ?>
					<tr>
						<td><?php echo $clubExecutive['title'].__(':') ?></td>
						<td class="text-right"><?php echo $this->Html->link($clubExecutive['user_name'], 'mailto:'.$clubExecutive['user_email']) ?></td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ($seasonSummary['Coach'] as $coach): ?>
					<tr>
						<td><?php echo __('Coach:') ?></td>
						<td class="text-right"><?php echo $this->Html->link($coach['name'], 'mailto:'.$coach['email']) ?></td>
					</tr>
				<?php endforeach; ?>
			</table>
		</div>
	</div>
</div>