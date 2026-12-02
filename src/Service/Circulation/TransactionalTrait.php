<?php

namespace App\Service\Circulation;

/**
 * Exécute une opération dans une transaction SQL.
 * Contrairement à EntityManager::wrapInTransaction(), un refus métier
 * (CirculationException) annule la transaction sans fermer l'EntityManager :
 * les règles sont vérifiées avant toute modification d'entité.
 */
trait TransactionalTrait
{
    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private function transactional(callable $operation): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $result = $operation();
            $this->em->flush();
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }
}
