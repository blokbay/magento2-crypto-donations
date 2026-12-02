<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Donations\Controller\Index;

use Blokbay\Donations\Model\Config;
use Blokbay\Donations\Model\Donations;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Message\ManagerInterface;

/**
 * Form submission (POST with form key, checked by Magento): checks the amount, records the donation and sends the
 * donor to the Blokbay payment page.
 */
class Start implements HttpPostActionInterface
{
    /**
     * @param RequestInterface $request
     * @param RedirectFactory $redirect
     * @param ManagerInterface $messages
     * @param Donations $donations
     * @param Config $config
     * @param RemoteAddress $remoteAddress
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RedirectFactory $redirect,
        private readonly ManagerInterface $messages,
        private readonly Donations $donations,
        private readonly Config $config,
        private readonly RemoteAddress $remoteAddress
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $result = $this->redirect->create();
        $res = $this->donations->start([
            'cfg' => $this->request->getParam('cfg'),
            'amount' => $this->request->getParam('amount'),
            'custom' => $this->request->getParam('custom'),
            'purpose' => $this->request->getParam('purpose'),
            'name' => $this->request->getParam('name'),
            'email' => $this->request->getParam('email'),
            'message' => $this->request->getParam('message'),
        ], (string) $this->remoteAddress->getRemoteAddress());
        if (!empty($res['url'])) {
            return $result->setUrl($res['url']);
        }
        $this->messages->addErrorMessage($this->errorText((string) ($res['error'] ?? 'api')));
        $back = (string) $this->request->getServer('HTTP_REFERER');
        return $back !== '' && strpos($back, $this->baseHost()) !== false ? $result->setUrl($back)
            : $result->setPath('blokbaydonate');
    }

    /**
     * Host of the store, to send the donor back only to a page of the store.
     *
     * @return string
     */
    private function baseHost(): string
    {
        return '//' . (string) $this->request->getHttpHost();
    }

    /**
     * Message of an error code.
     *
     * @param string $code
     * @return string
     */
    private function errorText(string $code): string
    {
        switch ($code) {
            case 'amount':
                $max = $this->config->max();
                return $max > 0
                    ? (string) __('Please choose an amount between %1 and %2.', max(1, $this->config->min()), $max)
                    : (string) __('Please choose an amount of at least %1.', max(1, $this->config->min()));
            case 'purpose':
                return (string) __('Please choose a purpose from the list.');
            case 'email':
                return (string) __('Please check the email address.');
            case 'rate':
                return (string) __('Too many attempts. Please try again in a few minutes.');
            case 'form':
                return (string) __('The form has changed. Please reload the page and try again.');
            case 'off':
                return (string) __('Crypto donations are not available at the moment.');
        }
        return (string) __('The crypto payment could not be created. Please try again in a few minutes.');
    }
}
