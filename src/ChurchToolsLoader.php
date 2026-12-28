<?php
declare(strict_types=1);

use CTApi\CTClient;
use CTApi\CTLog;
use CTApi\Exceptions\CTConnectException;
use CTApi\Exceptions\CTRequestException;
use CTApi\Utils\CTResponseUtil;

/**
 * Reads group relations and meetings with as few ChurchTools calls as possible.
 */
class ChurchToolsLoader
{
    public const PAGE_SIZE = 100;

    /** @var array<int, array{children: int[], parents: int[]}> */
    private array $relations = [];
    /** @var array<int, array> meetings already loaded, by group id */
    private array $meetings = [];
    /** @var int[] */
    private array $groupIds;

    /** @param array $groups groups of the given type */
    public function __construct(private array $groups, int $groupType, private string $fromDate, private string $endDate)
    {
        $this->groupIds = array_map(fn($group) => (int) $group->getId(), $groups);
        $this->loadHierarchies($groupType);
    }

    /** One call returns the relations of all groups, instead of two calls for each group. */
    private function loadHierarchies(int $groupType): void
    {
        try {
            for ($page = 1; array_diff($this->groupIds, array_keys($this->relations)); $page++) {
                $response = CTClient::getClient()->get('/api/groups/hierarchies', ['query' => [
                    'group_type_ids' => [$groupType], 'limit' => self::PAGE_SIZE, 'page' => $page,
                ]]);
                $known = count($this->relations);
                foreach (CTResponseUtil::dataAsArray($response) as $entry) {
                    $this->relations[(int) $entry['groupId']] = [
                        'children' => array_map('intval', $entry['children'] ?? []),
                        'parents' => array_map('intval', $entry['parents'] ?? []),
                    ];
                }
                if (count($this->relations) === $known) {
                    break; // Nothing new, there are no more pages
                }
            }
        } catch (CTConnectException $e) {
            throw $e;
        } catch (CTRequestException $e) {
            // Groups without known relations are asked one by one
            CTLog::getLog()->warning('Group hierarchies are not available: ' . $e->getMessage());
        }
    }

    public function hasChildren($group): bool
    {
        $children = $this->relations[(int) $group->getId()]['children'] ?? null;
        if ($children === []) {
            return false;
        }
        if ($children !== null && array_intersect($children, $this->groupIds)) {
            return true;
        }
        // Unknown, or only children outside of our groups: ask, since only visible children count
        return count($group->requestGroupChildren()->get()) > 0;
    }

    /**
     * Returns the meetings of the group followed by the ones of its parents, as arrays from the API.
     * The GroupMeeting model of churchtools-api 2.1 can't be used, it drops the feedback fields (pollResult).
     */
    public function getMeetingsWithParents($group): array
    {
        $id = (int) $group->getId();
        $parentIds = $this->relations[$id]['parents']
            ?? array_map(fn($parent) => (int) $parent->getId(), $group->requestGroupParents()->get());
        return array_merge(...array_map([$this, 'getMeetings'], [$id, ...$parentIds]));
    }

    private function getMeetings(int $groupId): array
    {
        if (!isset($this->meetings[$groupId])) {
            try {
                $response = CTClient::getClient()->get(
                    "/api/groups/$groupId/meetings",
                    ['query' => ['start_date' => $this->fromDate, 'end_date' => $this->endDate]]
                );
                // Older servers only send dateFrom
                $this->meetings[$groupId] = array_map(
                    fn($meeting) => $meeting + ['startDate' => $meeting['dateFrom'] ?? null],
                    CTResponseUtil::dataAsArray($response)
                );
            } catch (CTConnectException $e) {
                throw $e;
            } catch (CTRequestException $e) {
                // For example a parent group which the user may not open
                CTLog::getLog()->warning("Get meetings for group id [$groupId] failed: " . $e->getMessage());
                $this->meetings[$groupId] = [];
            }
        }
        return $this->meetings[$groupId];
    }
}
