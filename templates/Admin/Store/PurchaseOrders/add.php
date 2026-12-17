<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StorePurchaseOrder $order
 * @var array $variants
 * @var array $products
 * @var \App\Model\Entity\StoreGroupOrder|null $groupOrder
 * @var array $prefill  Suggested lines when raised from a group order
 */

use App\Lib\LocalDate;

$this->assign('title', __('New Restock'));

$groupOrderName = $groupOrder?->meet?->name ?? $groupOrder?->season?->name ?? __('Group order');
$pastDeadline   = $groupOrder?->deadline && $groupOrder->deadline->getTimestamp() < time();
?>

<?php if ($groupOrder): ?>
<div class="alert <?= $pastDeadline ? 'alert-info' : 'alert-warning' ?> d-flex align-items-start gap-2">
    <i class="bi <?= $pastDeadline ? 'bi-info-circle-fill' : 'bi-exclamation-triangle-fill' ?> mt-1" aria-hidden="true"></i>
    <div>
        <strong><?= __('Ordering for: {0}', hd($groupOrderName)) ?></strong>
        <div class="small">
            <?= __('Quantities are what members have already paid for. Change them freely, and add lines for anything else the club wants in the same order.') ?>
            <?php if (!$pastDeadline && $groupOrder->deadline): ?>
                <br><?= __('The group order is still open until {0}, so members may still add to it.',
                    LocalDate::moment($groupOrder->deadline)) ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>
<div class="mb-3">
    <?= $this->element('admin/back_button', ['default' => '/admin/store/purchase-orders']) ?>
</div>

<?= $this->Form->create($order, ['url' => $this->request->getRequestTarget(), 'id' => 'restock-form']) ?>
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('The order') ?></div>
            <div class="card-body">
                <?= $this->Form->control('supplier', ['label' => __('Supplier'), 'required' => false]) ?>
                <?= $this->Form->control('reference', ['label' => __('Invoice / order number'), 'required' => false]) ?>
                <?= $this->Form->control('ordered_on', ['type' => 'date', 'label' => __('Ordered on'), 'value' => $order->ordered_on ?? date('Y-m-d')]) ?>

                <div class="row g-2">
                    <div class="col-6">
                        <?= $this->Form->control('tax_amount', ['type' => 'number', 'step' => '0.01', 'min' => '0', 'label' => __('Tax ($)'), 'value' => $order->tax_amount ?? '0.00']) ?>
                    </div>
                    <div class="col-6">
                        <?= $this->Form->control('shipping_amount', ['type' => 'number', 'step' => '0.01', 'min' => '0', 'label' => __('Shipping ($)'), 'value' => $order->shipping_amount ?? '0.00']) ?>
                    </div>
                </div>
                <div class="form-text mb-3">
                    <?= __('Charged across the whole order. Each product takes the same share of these as it does of the goods total.') ?>
                </div>

                <?= $this->Form->control('notes', ['type' => 'textarea', 'rows' => 3, 'label' => __('Notes'), 'required' => false]) ?>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="d-flex align-items-center card-header">
                <span class="fw-semibold"><?= __('Products ordered') ?></span>
                <div class="btn-group btn-group-sm ms-auto">
                    <button type="button" class="btn btn-outline-primary" id="add-line">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= __('Add a line') ?>
                    </button>
                    <?php if (!empty($prefill)): ?>
                    <button type="button" class="btn btn-outline-secondary" id="use-requested"
                            title="<?= h(__('Order everything members asked for, paid or not')) ?>">
                        <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i><?= __('Use requested quantities') ?>
                    </button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#new-size">
                        <i class="bi bi-rulers me-1" aria-hidden="true"></i><?= __('New size') ?>
                    </button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#new-product">
                        <i class="bi bi-bag-plus me-1" aria-hidden="true"></i><?= __('New product') ?>
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 align-middle" id="lines">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Product') ?></th>
                            <th style="width:6rem" class="text-end"><?= __('Qty') ?></th>
                            <th style="width:9rem" class="text-end"><?= __('Unit cost ($)') ?></th>
                            <th style="width:8rem" class="text-end"><?= __('Line') ?></th>
                            <th style="width:3rem"></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                    <tfoot class="table-light">
                        <tr>
                            <td colspan="3" class="fw-semibold text-end"><?= __('Goods total') ?></td>
                            <td class="text-end fw-bold" id="goods-total">$0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="card-footer bg-white small text-muted">
                <?= __('Enter the price before tax and shipping. Every size is ordered separately, because that is how they arrive.') ?>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Restock') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/store/purchase-orders', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>

<?php /* ── Quick-add: a new size on a product already sold ── */ ?>
<div class="modal fade" id="new-size" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Add a size') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label" for="ns-product"><?= __('Product') ?></label>
                    <select class="form-select" id="ns-product">
                        <?php foreach ($products as $id => $name): ?>
                        <option value="<?= (int)$id ?>"><?= h($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="ns-size"><?= __('Size') ?></label>
                    <input type="text" class="form-control" id="ns-size" placeholder="<?= __('e.g. Medium') ?>">
                </div>
                <div class="mb-0">
                    <label class="form-label" for="ns-price"><?= __('Selling price ($)') ?></label>
                    <input type="number" step="0.01" min="0" class="form-control" id="ns-price">
                    <div class="form-text"><?= __('Leave blank to use the product’s own price.') ?></div>
                </div>
                <div class="alert alert-danger d-none mt-3" id="ns-error"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="ns-save"><?= __('Add and put on the order') ?></button>
            </div>
        </div>
    </div>
</div>

<?php /* ── Quick-add: something the club has never sold ── */ ?>
<div class="modal fade" id="new-product" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('New product') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label" for="np-name"><?= __('Name') ?></label>
                    <input type="text" class="form-control" id="np-name">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="np-size"><?= __('First size') ?></label>
                    <input type="text" class="form-control" id="np-size" placeholder="<?= __('Leave blank if it has only one') ?>">
                </div>
                <div class="mb-0">
                    <label class="form-label" for="np-price"><?= __('Selling price ($)') ?></label>
                    <input type="number" step="0.01" min="0" class="form-control" id="np-price" value="0.00">
                </div>
                <div class="form-text mt-2">
                    <?= __('Enough to get it on the order. Photos, description and the other language are added on the product screen later.') ?>
                </div>
                <div class="alert alert-danger d-none mt-3" id="np-error"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="np-save"><?= __('Create and put on the order') ?></button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // Lines are added as they are needed rather than offered as a fixed block of
    // spares: a restock is as long as it is, and every size is its own line.
    var variants = <?= json_encode(array_map(fn($id, $label) => ['id' => (int)$id, 'label' => $label],
        array_keys($variants), array_values($variants)), JSON_UNESCAPED_UNICODE) ?>;
    var csrf     = document.querySelector('#restock-form input[name="_csrfToken"]');
    var tbody    = document.querySelector('#lines tbody');
    var index    = 0;

    function optionsHtml(selected) {
        var html = '<option value="">' + <?= json_encode(__('— choose —')) ?> + '</option>';
        variants.forEach(function (v) {
            html += '<option value="' + v.id + '"' + (v.id === selected ? ' selected' : '') + '>'
                 + v.label.replace(/</g, '&lt;') + '</option>';
        });
        return html;
    }

    function addLine(variantId) {
        var i  = index++;
        var tr = document.createElement('tr');
        tr.innerHTML =
            '<td><select class="form-select form-select-sm" name="store_purchase_order_items[' + i + '][store_product_variant_id]">'
            + optionsHtml(variantId || null) + '</select></td>'
            + '<td><input type="number" min="1" value="1" class="form-control form-control-sm text-end qty" '
            + 'name="store_purchase_order_items[' + i + '][quantity]"></td>'
            + '<td><input type="number" min="0" step="0.01" value="0.00" class="form-control form-control-sm text-end cost" '
            + 'name="store_purchase_order_items[' + i + '][unit_cost]"></td>'
            + '<td class="text-end line-total">$0.00</td>'
            + '<td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger drop" '
            + 'aria-label="' + <?= json_encode(__('Remove this line')) ?> + '"><i class="bi bi-x-lg"></i></button></td>';
        tbody.appendChild(tr);
        recalc();
        return tr;
    }

    function recalc() {
        var total = 0;
        tbody.querySelectorAll('tr').forEach(function (tr) {
            var qty  = parseInt(tr.querySelector('.qty').value, 10) || 0;
            var cost = parseFloat(tr.querySelector('.cost').value) || 0;
            var line = Math.round(qty * cost * 100) / 100;
            tr.querySelector('.line-total').textContent = '$' + line.toFixed(2);
            total += line;
        });
        document.getElementById('goods-total').textContent = '$' + total.toFixed(2);
    }

    tbody.addEventListener('input', recalc);
    tbody.addEventListener('click', function (e) {
        var drop = e.target.closest('.drop');
        if (drop) { drop.closest('tr').remove(); recalc(); }
    });
    document.getElementById('add-line').addEventListener('click', function () { addLine(); });

    // A product created here has to appear in every line's list, not just the
    // one it was added for.
    function registerVariant(v) {
        variants.push(v);
        tbody.querySelectorAll('select').forEach(function (sel) {
            var keep = sel.value;
            sel.innerHTML = optionsHtml(keep ? parseInt(keep, 10) : null);
        });
        addLine(v.id);
    }

    function post(url, body, errorBox, modalId) {
        errorBox.classList.add('d-none');
        var data = new FormData();
        Object.keys(body).forEach(function (k) { data.append(k, body[k]); });
        if (csrf) { data.append('_csrfToken', csrf.value); }

        fetch(url, { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok || res.j.error) {
                    errorBox.textContent = res.j.error || <?= json_encode(__('That could not be saved.')) ?>;
                    errorBox.classList.remove('d-none');
                    return;
                }
                registerVariant({ id: res.j.id, label: res.j.label });
                bootstrap.Modal.getInstance(document.getElementById(modalId)).hide();
            })
            .catch(function () {
                errorBox.textContent = <?= json_encode(__('That could not be saved.')) ?>;
                errorBox.classList.remove('d-none');
            });
    }

    document.getElementById('np-save').addEventListener('click', function () {
        post('/admin/store/purchase-orders/quick-add-product', {
            name: document.getElementById('np-name').value,
            size: document.getElementById('np-size').value,
            base_price: document.getElementById('np-price').value
        }, document.getElementById('np-error'), 'new-product');
    });

    document.getElementById('ns-save').addEventListener('click', function () {
        post('/admin/store/purchase-orders/quick-add-variant', {
            store_product_id: document.getElementById('ns-product').value,
            size: document.getElementById('ns-size').value,
            price: document.getElementById('ns-price').value
        }, document.getElementById('ns-error'), 'new-size');
    });

    // Raised from a group order: start from what the members have paid for.
    var prefill = <?= json_encode($prefill ?? [], JSON_UNESCAPED_UNICODE) ?>;
    if (prefill.length) {
        prefill.forEach(function (line) {
            var tr = addLine(line.variant_id);
            tr.querySelector('.qty').value = line.quantity;
            tr.dataset.requested = line.paid + line.unpaid;
            if (line.unpaid > 0) {
                var cell = tr.querySelector('td');
                var note = document.createElement('div');
                note.className = 'small text-muted';
                note.textContent = <?= json_encode(__('{0} paid, {1} not paid yet')) ?>
                    .replace('{0}', line.paid).replace('{1}', line.unpaid);
                cell.appendChild(note);
            }
        });
        recalc();

        var useRequested = document.getElementById('use-requested');
        if (useRequested) {
            useRequested.addEventListener('click', function () {
                tbody.querySelectorAll('tr').forEach(function (tr) {
                    if (tr.dataset.requested) { tr.querySelector('.qty').value = tr.dataset.requested; }
                });
                recalc();
            });
        }
    } else {
        addLine(); // Start with one, so the form is usable without a click.
    }
}());
</script>
