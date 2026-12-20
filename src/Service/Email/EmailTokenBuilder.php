<?php
declare(strict_types=1);

namespace App\Service\Email;

use App\Lib\LocalDate;
use App\Model\Entity\ClubExecutiveRequest;
use App\Service\MeetEntries\AdminEntries;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\MeetEntries\EnteredEvents;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Number;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;

/**
 * Builds the {{token}} => value map for an event's source entity, in a given
 * recipient locale. Replaces the hard-coded body assembly in the legacy mailers.
 *
 * Scalar tokens are produced directly; richer composite HTML tokens (order
 * recaps, practice tables) can be added per model over time. Unknown models
 * return an empty map (template tokens then render literally — never fatal).
 */
class EmailTokenBuilder
{
    use LocatorAwareTrait;

    /**
     * The public base URL for absolute links/images in emails. Prefers the
     * admin-configured `full_base_url` site setting (so it is correct even when an
     * email is sent outside a web request); falls back to the request-derived
     * Router base. No trailing slash.
     */
    public static function siteBaseUrl(): string
    {
        $val = \Cake\ORM\TableRegistry::getTableLocator()->get('SiteSettings')
            ->find()->where(['SiteSettings.setting_key' => 'full_base_url'])->first()?->setting_value;
        $val = is_string($val) ? trim($val) : '';

        return $val !== '' ? rtrim($val, '/') : rtrim((string)Router::fullBaseUrl(), '/');
    }

    /**
     * Render an item line array (product/variant/qty) as an HTML table — the
     * {{order.items}} composite token for store/group-order emails. When a line
     * carries a `variant_id`, a thumbnail of the variant's (or product's) photo
     * is shown so buyers and executives see what was purchased.
     *
     * @param array<int, array{product?:string, variant?:string, qty?:int, variant_id?:int}> $lines
     */
    public static function itemsHtml(array $lines): string
    {
        if (empty($lines)) {
            return '';
        }
        $variantIds = array_values(array_filter(array_map(fn($l) => (int)($l['variant_id'] ?? 0), $lines)));
        $names      = self::variantNames($variantIds);
        $photos     = $variantIds ? self::resolveVariantPhotos($variantIds) : [];
        $hasPhotos  = !empty($photos);

        $cell = 'padding:8px 12px;border-bottom:1px solid #dee2e6';
        $th   = $cell . ';background:#f8f9fa;text-align:left';

        $html = '<table style="width:100%;border-collapse:collapse;margin:16px 0"><thead><tr>'
              . ($hasPhotos ? '<th style="' . $th . ';width:60px"></th>' : '')
              . '<th style="' . $th . '">' . __('Product') . '</th>'
              . '<th style="' . $th . '">' . __('Variant') . '</th>'
              . '<th style="' . $th . ';text-align:center">' . __('Qty') . '</th>'
              . '</tr></thead><tbody>';
        foreach ($lines as $l) {
            $html .= '<tr>';
            if ($hasPhotos) {
                $src = $photos[(int)($l['variant_id'] ?? 0)] ?? '';
                $html .= '<td style="' . $cell . '">'
                       . ($src !== '' ? '<img src="' . h($src) . '" alt="" width="48" style="width:48px;height:48px;object-fit:contain;border-radius:4px;background:#f8f9fa">' : '')
                       . '</td>';
            }
            [$product, $variant] = $names[(int)($l['variant_id'] ?? 0)] ?? [$l['product'] ?? '', $l['variant'] ?? ''];
            $html .= '<td style="' . $cell . '">' . h($product) . '</td>'
                   . '<td style="' . $cell . '">' . h($variant) . '</td>'
                   . '<td style="' . $cell . ';text-align:center">' . (int)($l['qty'] ?? 0) . '</td>'
                   . '</tr>';
        }

        return $html . '</tbody></table>';
    }

    /**
     * What is bought, in the language now set, whatever the one it was chosen or listed in.
     *
     * @param list<int> $ids
     * @return array<int, array{string, string}> Product and variant, by variant.
     */
    private static function variantNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $names = [];
        $variants = TableRegistry::getTableLocator()->get('StoreProductVariants')->find()
            ->contain(['StoreProducts'])
            ->where(['StoreProductVariants.id IN' => $ids])
            ->all();
        /** @var \App\Model\Entity\StoreProductVariant $variant */
        foreach ($variants as $variant) {
            $product = trim((string)($variant->store_product->name ?? ''));
            if ($product !== '') {
                $names[$variant->id] = [$product, $variant->variant_name];
            }
        }

        return $names;
    }

    /**
     * " for the Spring Meet": what something was bought for, to follow a word in a sentence. The name
     * is read again, in the language now set.
     */
    public static function forWhat(?EntityInterface $about): string
    {
        $source = (string)$about?->getSource();
        if ($about === null || $source === '') {
            return '';
        }
        $row = TableRegistry::getTableLocator()->get($source)->find()
            ->where([$source . '.id' => $about->get('id')])
            ->first();
        $name = trim((string)$row?->get('name'));

        return $name === '' ? '' : ' ' . __('for {0}', $name);
    }

    /**
     * Resolve an absolute photo URL per variant id (variant photo preferred, else
     * the product's first photo) for use in emails. Two batched queries.
     *
     * @param array<int, int> $variantIds
     * @return array<int, string> variant_id => absolute URL
     */
    private static function resolveVariantPhotos(array $variantIds): array
    {
        $variantIds = array_values(array_unique(array_map('intval', $variantIds)));
        if (empty($variantIds)) {
            return [];
        }
        $locator = \Cake\ORM\TableRegistry::getTableLocator();
        $photos  = $locator->get('StoreProductPhotos');

        $productOf = [];
        foreach ($locator->get('StoreProductVariants')->find()
            ->select(['id', 'store_product_id'])
            ->where(['StoreProductVariants.id IN' => $variantIds])->all() as $v) {
            $productOf[(int)$v->id] = (int)$v->store_product_id;
        }

        $variantPhoto = [];
        foreach ($photos->find()
            ->where(['StoreProductPhotos.store_product_variant_id IN' => $variantIds])
            ->orderBy(['StoreProductPhotos.display_order' => 'ASC', 'StoreProductPhotos.id' => 'ASC'])->all() as $p) {
            $variantPhoto[(int)$p->store_product_variant_id] ??= (string)$p->file_path;
        }

        $productPhoto = [];
        $productIds = array_values(array_unique($productOf));
        if ($productIds) {
            foreach ($photos->find()
                ->where([
                    'StoreProductPhotos.store_product_id IN' => $productIds,
                    'StoreProductPhotos.store_product_variant_id IS' => null,
                ])
                ->orderBy(['StoreProductPhotos.display_order' => 'ASC', 'StoreProductPhotos.id' => 'ASC'])->all() as $p) {
                $productPhoto[(int)$p->store_product_id] ??= (string)$p->file_path;
            }
        }

        $base = self::siteBaseUrl();
        $out  = [];
        foreach ($variantIds as $vid) {
            $path = $variantPhoto[$vid] ?? ($productPhoto[$productOf[$vid] ?? 0] ?? '');
            if ($path === '') {
                continue;
            }
            $out[$vid] = preg_match('#^https?://#', $path) ? $path : $base . '/' . ltrim($path, '/');
        }

        return $out;
    }

    /**
     * Upcoming-practices table — the {{membership.next_practices}} token.
     *
     * @param array<int, object> $practices SeasonPractice entities (date/start_time/end_time/place)
     */
    public static function practicesHtml(array $practices): string
    {
        if (empty($practices)) {
            return '';
        }
        $cell = 'padding:8px 12px;border-bottom:1px solid #f1f3f5';
        $th   = 'padding:8px 12px;border-bottom:1px solid #dee2e6;background:#f1f3f5;text-align:left';
        $fmtTime = function ($t): string {
            if ($t instanceof \DateTimeInterface || $t instanceof \Cake\I18n\Time) {
                return $t->i18nFormat(\IntlDateFormatter::SHORT);
            }

            return $t ? substr((string)$t, 0, 5) : '';
        };

        $html = '<h3 style="margin:24px 0 8px;font-size:1.05em">' . __('Upcoming Practices') . '</h3>'
              . '<table style="width:100%;border-collapse:collapse;margin:8px 0;font-size:0.9em"><thead><tr>'
              . '<th style="' . $th . '">' . __('Date') . '</th>'
              . '<th style="' . $th . '">' . __('Time') . '</th>'
              . '<th style="' . $th . '">' . __('Location') . '</th>'
              . '</tr></thead><tbody>';
        foreach ($practices as $p) {
            $date = is_object($p->date ?? null) ? h(LocalDate::parts($p->date, 'yMMMEd')) : h($p->date ?? '');
            $time = h($fmtTime($p->start_time ?? null)) . ' – ' . h($fmtTime($p->end_time ?? null));
            $loc  = h($p->place?->name ?? '—');
            $html .= '<tr><td style="' . $cell . '">' . $date . '</td><td style="' . $cell . '">' . $time . '</td><td style="' . $cell . '">' . $loc . '</td></tr>';
        }

        return $html . '</tbody></table>';
    }

    /**
     * Itemised order recap (regular membership fee − rebates + store + group) —
     * the {{membership.order_recap}} token. Mirrors the wizard's pay-step summary.
     *
     * @param float $regularFee Pre-rebate package fee.
     * @param array $rebates    [['label'=>string, 'amount'=>float], ...]
     * @param array $purchases  ['regular'=>[], 'group'=>[], 'regularTotal'=>float, 'groupTotal'=>float]
     */
    public static function orderRecapHtml(string $seasonName, float $regularFee, array $rebates, array $purchases): string
    {
        $regular     = $purchases['regular'] ?? [];
        $group       = $purchases['group']   ?? [];
        $rebateTotal = array_sum(array_map(fn($r) => (float)($r['amount'] ?? 0), $rebates));
        $grand       = $regularFee - $rebateTotal
                     + (float)($purchases['regularTotal'] ?? 0) + (float)($purchases['groupTotal'] ?? 0);
        // Named, because a command has no currency of its own: it printed "¤12.50".
        $currency    = TableRegistry::getTableLocator()->get('SiteSettings')->currency();
        $money       = fn(float $v): string => Number::currency($v, $currency);

        $cellL = 'padding:8px 12px;border-bottom:1px solid #f1f3f5';
        $cellR = $cellL . ';text-align:right;white-space:nowrap';

        $base = self::siteBaseUrl();
        $abs  = function (?string $p) use ($base): string {
            if (!$p) {
                return '';
            }

            return preg_match('#^https?://#', $p) ? $p : $base . '/' . ltrim($p, '/');
        };

        $rows = '<tr><td style="' . $cellL . '">' . h(__('{0} membership', $seasonName)) . '</td>'
              . '<td style="' . $cellR . '">' . $money($regularFee) . '</td></tr>';
        foreach ($rebates as $rebate) {
            $rows .= '<tr><td style="' . $cellL . ';color:#198754">' . h((string)($rebate['label'] ?? __('Rebate'))) . '</td>'
                   . '<td style="' . $cellR . ';color:#198754">&minus; ' . $money((float)($rebate['amount'] ?? 0)) . '</td></tr>';
        }
        foreach (array_merge($regular, $group) as $line) {
            $src = $abs($line['image'] ?? null);
            $img = $src !== ''
                ? '<img src="' . h($src) . '" alt="" width="32" style="width:32px;height:32px;object-fit:contain;border-radius:4px;background:#f8f9fa;vertical-align:middle;margin-right:8px">'
                : '';
            $label = h($line['name'] ?? '');
            if (!empty($line['size'])) {
                $label .= ' (' . h($line['size']) . ')';
            }
            if ((int)($line['qty'] ?? 1) > 1) {
                $label .= ' &times; ' . (int)$line['qty'];
            }
            $rows .= '<tr><td style="' . $cellL . '">' . $img . $label . '</td>'
                   . '<td style="' . $cellR . '">' . $money((float)($line['line_total'] ?? 0)) . '</td></tr>';
        }

        return '<h3 style="margin:24px 0 8px;font-size:1.05em">' . __('Order Summary') . '</h3>'
             . '<table style="width:100%;border-collapse:collapse;font-size:0.92em"><tbody>' . $rows . '</tbody>'
             . '<tfoot><tr>'
             . '<td style="padding:10px 12px;border-top:2px solid #dee2e6;font-weight:600">' . h(__('Total')) . '</td>'
             . '<td style="padding:10px 12px;border-top:2px solid #dee2e6;font-weight:600;text-align:right">' . $money($grand) . '</td>'
             . '</tr></tfoot></table>';
    }

    /**
     * @return array<string, string>
     */
    public function build(string $model, EntityInterface $entity, string $locale): array
    {
        return match ($model) {
            'SeasonMemberships'        => $this->seasonMembership($entity, $locale),
            'Users'                    => $this->user($entity) + ['registration.cta' => $this->registrationCta($locale)],
            'MeetSwimmerRegistrations' => $this->meetRegistration($entity, $locale),
            'MeetVolunteers'           => $this->meetVolunteer($entity, $locale),
            'ClubExecutives'           => $this->seasonRoleAssignment($entity, $locale, 'ClubExecutiveRoles', 'club_executive_role_id'),
            'ClubCoaches'              => $this->seasonRoleAssignment($entity, $locale, 'ClubCoachRoles', 'club_coach_role_id'),
            'ClubExecutiveRequests'    => $this->executiveRequest($entity, $locale),
            default                    => [],
        };
    }

    /**
     * A change to the executives that was asked for, or decided. Whoever decides sees everything that
     * waits for the season, since what was asked together is announced once.
     *
     * @return array<string, string>
     */
    private function executiveRequest(EntityInterface $request, string $locale): array
    {
        $requests = $this->fetchTable('ClubExecutiveRequests');
        $with = ['Users', 'ClubExecutiveRoles', 'CreatedBy', 'Seasons' => ['finder' => 'translations']];
        /** @var \App\Model\Entity\ClubExecutiveRequest $request */
        $request = $requests->get($request->get('id'), contain: $with);
        $waiting = $requests->find('waiting')
            ->where(['ClubExecutiveRequests.season_id' => $request->season_id])
            ->all();
        $lines = [];
        /** @var \App\Model\Entity\ClubExecutiveRequest $one */
        foreach ($waiting as $one) {
            $lines[] = '<li>' . h($one->what) . '</li>';
        }

        return [
            'requester.name' => (string)($request->createdBy->full_name ?? ''),
            'season.name' => $this->translated($request->season, 'name', $locale),
            'request.what' => $request->what,
            'request.outcome' => $request->status === ClubExecutiveRequest::APPROVED ? __('Approved') : __('Refused'),
            'request.changes' => $lines === [] ? '' : '<ul>' . implode('', $lines) . '</ul>',
            'request.url' => Router::url('/admin/club/executive-requests', true),
        ];
    }

    /**
     * Tokens for a season-scoped role assignment (executive/coach): the assigned
     * person, the season, and the role name.
     *
     * @return array<string, string>
     */
    private function seasonRoleAssignment(EntityInterface $e, string $locale, string $roleTable, string $roleFk): array
    {
        $tokens = [];

        if ($e->get('user_id')) {
            $user = $this->fetchTable('Users')->find()
                ->select(['first_name', 'last_name', 'email', 'username'])
                ->where(['Users.id' => $e->get('user_id')])->first();
            if ($user) {
                $tokens += $this->user($user);
            }
        }
        if ($e->get('season_id')) {
            $season = $this->fetchTable('Seasons')->find('translations')
                ->where(['Seasons.id' => $e->get('season_id')])->first();
            $tokens['season.name'] = $season ? $this->translated($season, 'name', $locale) : '';
        }
        if ($e->get($roleFk)) {
            $role = $this->fetchTable($roleTable)->find()
                ->where([$roleTable . '.id' => $e->get($roleFk)])->first();
            $tokens['role.name'] = (string)($role?->name ?? '');
        }

        return $tokens;
    }

    /**
     * @return array<string, string>
     */
    private function meetRegistration(EntityInterface $reg, string $locale): array
    {
        $swimmer = $reg->has('meet_swimmer') ? $reg->get('meet_swimmer') : null;
        if ($swimmer === null && $reg->get('meet_swimmer_id')) {
            $swimmer = $this->fetchTable('MeetSwimmers')->find()
                ->where(['MeetSwimmers.id' => $reg->get('meet_swimmer_id')])->first();
        }

        $tokens = [
            'user.first_name'    => (string)($swimmer?->first_name ?? ''),
            'user.last_name'     => (string)($swimmer?->last_name ?? ''),
            'user.email'         => (string)($swimmer?->email ?? ''),
            'registration.total' => number_format((float)($reg->get('total_amount') ?? 0), 2),
            'registration.event_list' => (new EnteredEvents())->html((string)$reg->get('id')),
        ];

        $meetId = $swimmer?->meet_id;
        if ($meetId) {
            $tokens += $this->meetTokens((int)$meetId, $locale);
            // The club may enter somebody in a meet whose page is closed to them (a test, or one it has not
            // published): their own link shows the entry either way.
            $tokens['meet.view_url'] = AdminEntries::isClubs($reg) && $reg->get('payment_token')
                ? (string)(new ClubEntryPayments())->payUrl($reg)
                : Router::url('/meets/complete/' . $meetId . '?reg=' . urlencode((string)$reg->get('id')), true);
        }

        return $tokens;
    }

    /**
     * @return array<string, string>
     */
    private function meetVolunteer(EntityInterface $v, string $locale): array
    {
        $tokens = [
            'user.first_name' => (string)($v->get('first_name') ?? ''),
            'user.last_name'  => (string)($v->get('last_name') ?? ''),
            'user.email'      => (string)($v->get('email') ?? ''),
        ];
        if ($v->get('meet_id')) {
            $tokens += $this->meetTokens((int)$v->get('meet_id'), $locale);
        }

        return $tokens;
    }

    /**
     * @return array<string, string>
     */
    private function meetTokens(int $meetId, string $locale): array
    {
        $meet = $this->fetchTable('Meets')->find('translations')
            ->where(['Meets.id' => $meetId])->first();

        return ['meet.name' => $meet ? $this->translated($meet, 'name', $locale) : ''];
    }

    /**
     * @return array<string, string>
     */
    private function user(EntityInterface $u): array
    {
        return [
            'user.first_name' => (string)($u->get('first_name') ?? '') ?: (string)($u->get('username') ?? ''),
            'user.last_name'  => (string)($u->get('last_name') ?? ''),
            'user.email'      => (string)($u->get('email') ?? ''),
            'user.username'   => (string)($u->get('username') ?? ''),
        ];
    }

    /**
     * A registration call-to-action block: a "register now" button when a season
     * is open for registration, otherwise a "check back later" message.
     * Built in the recipient's locale (the registrant's, during sign-up).
     */
    private function registrationCta(string $locale): string
    {
        $season = $this->fetchTable('Seasons')->find('translations')
            ->find('currentRegistrationSeason')
            ->first();

        if ($season) {
            $name = $this->translated($season, 'name', $locale);
            $url  = Router::url('/seasons/register/' . $season->get('id'), true);

            return '<p>' . __('Registration for the {0} season is open now — we\'d love to have you!', '<strong>' . h($name) . '</strong>') . '</p>'
                 . '<p style="text-align:center;margin:24px 0;">'
                 . '<a href="' . h($url) . '" style="display:inline-block;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;background:#0d6efd;color:#fff;">'
                 . __('Register for the Season') . '</a></p>';
        }

        $site = Router::url('/', true);

        return '<p>' . __('There\'s no season open for registration just yet. Check back at {0} from time to time — we\'ll open the next season soon!', '<a href="' . h($site) . '">' . h($site) . '</a>') . '</p>';
    }

    /**
     * @return array<string, string>
     */
    private function seasonMembership(EntityInterface $m, string $locale): array
    {
        $tokens = [];

        // Subject user
        $userId = $m->get('user_id');
        if ($userId) {
            $user = $this->fetchTable('Users')->find()
                ->select(['first_name', 'last_name', 'email', 'username'])
                ->where(['Users.id' => $userId])->first();
            if ($user) {
                $tokens += $this->user($user);
            }
        }

        // Season name (translatable)
        $seasonId = $m->get('season_id');
        if ($seasonId) {
            $season = $this->fetchTable('Seasons')->find('translations')
                ->where(['Seasons.id' => $seasonId])->first();
            $tokens['season.name'] = $season ? $this->translated($season, 'name', $locale) : '';
        }

        // Package name (translatable)
        $pkgId = $m->get('season_membership_package_id');
        if ($pkgId) {
            /** @var \App\Model\Entity\SeasonMembershipPackage|null $pkg */
            $pkg = $this->fetchTable('SeasonMembershipPackages')->find('translations')
                ->where(['SeasonMembershipPackages.id' => $pkgId])->first();
            $audience = $pkg?->audienceLabel();
            $tokens['membership.package'] = $pkg
                ? $this->translated($pkg, 'name', $locale) . ($audience !== null ? ' (' . $audience . ')' : '')
                : '';
        }

        $tokens['membership.total']    = number_format((float)($m->get('total_cost') ?? 0), 2);
        $tokens['membership.fee']      = $tokens['membership.total']; // alias used by coach invite
        // Outstanding balance the member still owes (honours rebates + any
        // already-received offline payment) — used by the admin-created invite.
        $tokens['membership.amount_due'] = number_format(
            $this->fetchTable('SeasonMemberships')->amountDue($m),
            2
        );
        $tokens['membership.view_url'] = Router::url('/seasons/registration-complete/' . $seasonId, true);
        // Coach invite "complete my membership" link.
        $tokens['membership.action_url'] = Router::url('/seasons/membership/' . $m->get('id'), true);
        // "Pay by card" link for the pay-later and rebate mails. Deliberately the
        // bare wizard entry rather than a numbered step: the wizard resumes at the
        // step the member left off on, which for anyone who owes money is the
        // payment step, and the step's number moves with the season's waiver and
        // store settings. Both templates referenced this token before anything
        // produced it, so the button rendered as a literal {{membership.payment_url}}.
        $tokens['membership.payment_url'] = Router::url('/seasons/register/' . $seasonId, true);
        // Optional note about the sign-in link's validity — populated by the caller
        // only for guests (whose action_url is a time-limited magic link); empty
        // for existing accounts, whose link routes through normal sign-in.
        $tokens['membership.link_note'] = '';

        // Composite HTML tokens — placeholders for now (filled by a richer provider later).
        $tokens['membership.order_recap']    = '';
        $tokens['membership.next_practices'] = '';

        return $tokens;
    }

    /**
     * Read a translatable field in the requested locale, falling back to the
     * entity's default value. Entity must have been loaded with find('translations').
     */
    private function translated(EntityInterface $entity, string $field, string $locale): string
    {
        $translations = $entity->get('_translations') ?? [];
        if (isset($translations[$locale]) && $translations[$locale]->get($field)) {
            return (string)$translations[$locale]->get($field);
        }

        return (string)($entity->get($field) ?? '');
    }
}
