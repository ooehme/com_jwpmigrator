<?php

namespace OliverOehme\Component\Jwpmigrator\Administrator\Service\Migration;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class ArticleRepository
{
    public function __construct(private DatabaseInterface $db)
    {
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        $query = $this->db->createQuery()
            ->select('a.*')
            ->select($this->db->quoteName('c.title', 'category_title'))
            ->from($this->db->quoteName('#__content', 'a'))
            ->leftJoin(
                $this->db->quoteName('#__categories', 'c')
                . ' ON ' . $this->db->quoteName('c.id') . ' = ' . $this->db->quoteName('a.catid')
            )
            ->order($this->db->quoteName('a.id') . ' ASC');

        return array_values($this->db->setQuery($query)->loadAssocList() ?: []);
    }

    /** @return array<string, mixed> */
    public function find(int $articleId): array
    {
        $query = $this->db->createQuery()
            ->select('*')
            ->from($this->db->quoteName('#__content'))
            ->where($this->db->quoteName('id') . ' = ' . $articleId);
        $article = $this->db->setQuery($query)->loadAssoc();
        if (!is_array($article)) {
            throw new \RuntimeException('Joomla-Beitrag ' . $articleId . ' wurde nicht gefunden.');
        }

        return $article;
    }
}
