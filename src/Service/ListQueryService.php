<?php

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;

/**
 * Applies allow-listed filters, sorting and offset/limit pagination to list
 * endpoints and returns the total number of matching rows.
 */
class ListQueryService
{
    public const DEFAULT_LIMIT = 50;
    public const MAX_LIMIT = 100;

    private $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    /**
     * @param array $forced Conditions that are always applied (field => value),
     *                      e.g. ['e.user' => 3] to scope a listing to one user.
     *
     * @return array{total: int, limit: int, offset: int, items: object[]}
     */
    public function paginate(Request $request, string $entityClass, array $config, array $forced = []): array
    {
        $limit = $this->readInt($request, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT);
        $offset = $this->readInt($request, 'offset', 0, 0, PHP_INT_MAX);

        $qb = $this->buildQuery($request, $entityClass, $config, $forced);

        $total = (int) (clone $qb)
            ->select('COUNT(e.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $sortParam = $request->query->get('sort', '');
        $sort = is_string($sortParam) && isset($config['sorts'][$sortParam])
            ? $config['sorts'][$sortParam]
            : $config['defaultSort'];

        $orderParam = $request->query->get('order', 'asc');
        $order = is_string($orderParam) && strtolower($orderParam) === 'desc' ? 'DESC' : 'ASC';

        $qb->orderBy($sort, $order)
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        return [
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'items' => $qb->getQuery()->getResult(),
        ];
    }

    /**
     * Counts matching rows using the same filters as paginate(), ignoring limit
     * and offset.
     */
    public function count(Request $request, string $entityClass, array $config, array $forced = []): int
    {
        $qb = $this->buildQuery($request, $entityClass, $config, $forced);

        return (int) $qb->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();
    }

    private function buildQuery(Request $request, string $entityClass, array $config, array $forced): QueryBuilder
    {
        $qb = $this->entityManager->getRepository($entityClass)->createQueryBuilder('e');
        $index = 0;

        foreach ($forced as $field => $value) {
            $parameter = 'forced'.$index++;
            $qb->andWhere($field.' = :'.$parameter)->setParameter($parameter, $value);
        }

        foreach ($config['filters'] ?? [] as $name => $definition) {
            $value = $request->query->get($name);
            if ($value === null || $value === '' || is_array($value)) {
                continue;
            }

            $field = $definition['field'];
            $operator = $definition['operator'] ?? 'eq';
            $value = $this->cast($value, $definition['type'] ?? 'string');

            if ($value === null) {
                continue;
            }

            $parameter = 'filter'.$index++;
            if ($operator === 'like') {
                $escaped = addcslashes($value, '%_\\');
                $qb->andWhere($field.' LIKE :'.$parameter.' ESCAPE \'\\\'')
                    ->setParameter($parameter, '%'.$escaped.'%');
                continue;
            }

            $comparison = $operator === 'gte' ? '>=' : ($operator === 'lte' ? '<=' : '=');
            $qb->andWhere($field.' '.$comparison.' :'.$parameter)->setParameter($parameter, $value);
        }

        return $qb;
    }

    private function readInt(Request $request, string $name, int $default, int $min, int $max): int
    {
        $raw = $request->query->get($name);
        if (!is_string($raw) && !is_int($raw)) {
            return $default;
        }
        if (!is_numeric($raw)) {
            return $default;
        }

        $value = (int) $raw;

        return $value < $min ? $default : min($value, $max);
    }

    /**
     * @return mixed|null Null means the filter is invalid and must be ignored.
     */
    private function cast($value, string $type)
    {
        if ($type === 'int') {
            return filter_var($value, FILTER_VALIDATE_INT) !== false ? (int) $value : null;
        }

        if ($type === 'bool') {
            $normalized = strtolower((string) $value);
            if (in_array($normalized, ['1', 'true', 'yes'], true)) {
                return true;
            }
            if (in_array($normalized, ['0', 'false', 'no'], true)) {
                return false;
            }

            return null;
        }

        if ($type === 'datetime') {
            try {
                return new \DateTime((string) $value);
            } catch (\Exception $e) {
                return null;
            }
        }

        return trim((string) $value);
    }
}
