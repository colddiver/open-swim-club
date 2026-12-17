<?php
/**
 * What the fields of a club event (club_event_fields) need outside their form: the editor, and a place
 * added without leaving the page.
 *
 * @var \App\View\AppView $this
 * @var array $placeTypes id => name
 * @var array $swimCourses id => name, for a pool added here
 */
?>
<?= $this->element('rich-text-editor') ?>
<?= $this->element('place_quick_add_modal', ['placeTypes' => $placeTypes, 'swimCourses' => $swimCourses]) ?>
<script>
document.getElementById('btn-new-place').addEventListener('click', function () {
    window.PlaceQuickAdd.open({ forClubEvents: true }, function (data) {
        var sel = document.getElementById('event-place-select');
        var opt = document.createElement('option');
        opt.value = String(data.id);
        opt.textContent = data.name;
        sel.appendChild(opt);
        sel.value = String(data.id);
    });
});
</script>
