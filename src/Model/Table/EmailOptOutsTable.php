<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Who asked not to get the club's newsletters and announcements, by address.
 *
 * A group email leaves them out (RecipientGroups). What is about them, such as a receipt, a sign-in
 * link or a registration, is not affected.
 *
 * @method \App\Model\Entity\EmailOptOut newEmptyEntity()
 * @method \App\Model\Entity\EmailOptOut newEntity(array $data, array $options = [])
 * @method \App\Model\Entity\EmailOptOut get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\EmailOptOut patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \App\Model\Entity\EmailOptOut|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class EmailOptOutsTable extends Table
{
    use OnceOnlyTrait;

    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('email_opt_outs');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator->requirePresence('email', 'create')->notEmptyString('email')->maxLength('email', 255);
    }

    public function isOut(string $email): bool
    {
        return $this->exists(['email' => self::normal($email)]);
    }

    /**
     * Stop, or start again, the newsletters to an address. Either way it ends as asked, however often it is.
     */
    public function setOut(string $email, bool $out): void
    {
        if (!$out) {
            $this->deleteManyOrFail($this->find()->where(['email' => self::normal($email)])->all());
        } elseif (!$this->isOut($email)) {
            $this->save($this->newEntity(['email' => self::normal($email)]));
        }
    }

    /**
     * The address changed: what its owner asked goes with them.
     */
    public function moved(string $from, string $to): void
    {
        if ($this->isOut($from)) {
            $this->setOut($to, true);
            $this->setOut($from, false);
        }
    }

    /**
     * Those of these addresses that asked not to be written to, in lower case.
     *
     * @param list<string> $emails
     * @return list<string>
     */
    public function among(array $emails): array
    {
        if ($emails === []) {
            return [];
        }
        $asked = array_flip(array_map(self::normal(...), $emails));
        $out = $this->find()->all()->extract('email')->toList();

        return array_values(array_filter($out, fn(string $email): bool => isset($asked[$email])));
    }

    private static function normal(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    protected function onceOnlyField(string $message): string
    {
        return 'email';
    }
}
