<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Service\Swim\SwimServiceRegistry;

/**
 * Turns swim-time services on and off, and controls whether members may fetch their
 * own times from their profile.
 *
 * Which services exist is code — a class implements the interface and registers itself.
 * This screen only decides which of them are used, so a service can be switched off
 * without a deploy when it breaks or a club stops using it.
 */
class ServicesController extends AppController
{
    public function index(): void
    {
        $settings = $this->fetchTable('SiteSettings')->findAsKeyValue();
        $clubs    = $this->fetchTable('SwimServiceClubs');
        $links    = $this->fetchTable('UserSwimServices');

        $rows = [];
        foreach (SwimServiceRegistry::all() as $identifier => $service) {
            // The club rows themselves, not just their codes: each service knows our club
            // under its own id, and seeing that id here is how an admin confirms this
            // service is pointed at the right club.
            $ownClubs = $clubs->find()
                ->where(['service_identifier' => $identifier, 'is_own_club' => true])
                ->orderBy(['club_code' => 'ASC'])
                ->all()
                ->toList();

            $rows[] = [
                'identifier'  => $identifier,
                'enabled'     => SwimServiceRegistry::isEnabled($identifier),
                'own_clubs'   => $ownClubs,
                'own_codes'   => $clubs->ownClubCodes($identifier),
                'club_count'  => $clubs->find()->where(['service_identifier' => $identifier])->count(),
                'link_count'  => $links->find()->where(['service_identifier' => $identifier])->count(),
                'club_search' => $service->supportsClubSearch(),
            ];
        }

        $this->set('services', $rows);
        $this->set('memberFetchEnabled', SwimServiceRegistry::memberFetchEnabled());
        $this->set('settings', $settings);
    }

    /**
     * POST: flip one service on or off.
     */
    public function toggleService(?string $identifier = null): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        if ($identifier === null || SwimServiceRegistry::get($identifier) === null) {
            $this->Flash->error(__('Unknown swim-time service.'));

            return $this->redirect(['action' => 'index']);
        }

        $enabled = !SwimServiceRegistry::isEnabled($identifier);
        $this->_writeSetting(SwimServiceRegistry::settingKey($identifier), $enabled);

        $this->Flash->success($enabled
            ? __('{0} is now on.', strtoupper($identifier))
            : __('{0} is now off. Nothing will contact it until you turn it back on.', strtoupper($identifier)));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * POST: flip the members' own "fetch my times" feature.
     */
    public function toggleMemberFetch(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $enabled = !SwimServiceRegistry::memberFetchEnabled();
        $this->_writeSetting(SwimServiceRegistry::SETTING_MEMBER_FETCH, $enabled);

        $this->Flash->success($enabled
            ? __('Members can now fetch their own times from their profile.')
            : __('Members can no longer fetch their own times. Identities they already linked stay visible so they can remove them.'));

        return $this->redirect(['action' => 'index']);
    }

    private function _writeSetting(string $key, bool $enabled): void
    {
        $settings = $this->fetchTable('SiteSettings');
        $row = $settings->find()->where(['setting_key' => $key])->first()
            ?? $settings->newEntity(['setting_key' => $key]);
        $row->setting_value = $enabled ? '1' : '0';
        $settings->saveOrFail($row);

        // The registry memoises settings per request; this save has to be visible to
        // the redirect that follows.
        SwimServiceRegistry::forgetSettings();
    }
}
