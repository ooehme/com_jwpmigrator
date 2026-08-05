<?php

namespace OliverOehme\Component\Jwpmigrator\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use OliverOehme\Component\Jwpmigrator\Administrator\Service\WordPressApiService;

final class ApiController extends BaseController
{
    public function authors(): void
    {
        $this->respond(function (WordPressApiService $service): array {
            $app = Factory::getApplication();

            return [
                'authors'    => $service->listAuthors(),
                'active_job' => $service->findActiveJob((int) $app->getIdentity()->id),
                'recent_job' => $service->findRecentCompletedJob((int) $app->getIdentity()->id),
            ];
        });
    }

    public function preview(): void
    {
        @set_time_limit(180);

        $this->respond(function (WordPressApiService $service): array {
            return $service->previewArticles();
        });
    }

    public function start(): void
    {
        @set_time_limit(180);

        $this->respond(function (WordPressApiService $service): array {
            $app      = Factory::getApplication();
            $authorId = $app->getInput()->post->getInt('wp_author');

            return $service->startJob((int) $app->getIdentity()->id, $authorId);
        });
    }

    public function next(): void
    {
        @set_time_limit(180);

        $this->respond(function (WordPressApiService $service): array {
            $app = Factory::getApplication();
            $job = trim((string) $app->getInput()->post->get('job', '', 'RAW'));

            return $service->transferNext($job, (int) $app->getIdentity()->id);
        });
    }

    public function skip(): void
    {
        $this->respond(function (WordPressApiService $service): array {
            $app = Factory::getApplication();
            $job = trim((string) $app->getInput()->post->get('job', '', 'RAW'));

            return $service->skipCurrent($job, (int) $app->getIdentity()->id);
        });
    }

    /** @param callable(WordPressApiService): array<string, mixed> $callback */
    private function respond(callable $callback): void
    {
        $app = Factory::getApplication();

        try {
            $this->checkToken('post');

            if (!$app->getIdentity()->authorise('core.manage', 'com_jwpmigrator')) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }

            $input    = $app->getInput();
            $service  = new WordPressApiService(
                Factory::getContainer()->get(DatabaseInterface::class),
                JPATH_ROOT,
                (string) $app->get('tmp_path'),
                Uri::root(),
                (string) $input->post->get('wp_url', '', 'RAW'),
                (string) $input->post->get('wp_username', '', 'RAW'),
                (string) $input->post->get('wp_password', '', 'RAW'),
                $input->post->getBool('wp_allow_certificate_name_mismatch')
            );
            $response = new JsonResponse($callback($service));
        } catch (\Throwable $error) {
            $app->setHeader('Status', $this->statusLine($error), true);
            $response = new JsonResponse(null, $error->getMessage(), true);
        }

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->setHeader('Cache-Control', 'no-store', true);
        echo $response;
        $app->close();
    }

    private function statusLine(\Throwable $error): string
    {
        $code = (int) $error->getCode();
        if ($code === 403) {
            return '403 Forbidden';
        }

        return $error instanceof \InvalidArgumentException ? '422 Unprocessable Entity' : '400 Bad Request';
    }
}
