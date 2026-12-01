<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use PsCheckout\Api\Http\Exception\PayPalException;
use PsCheckout\Core\Exception\PsCheckoutException;
use PsCheckout\Core\Order\Exception\Handler\OrderCreationExceptionHandler;
use PsCheckout\Core\PayPal\Order\Action\CreatePayPalOrderAction;
use PsCheckout\Core\PayPal\Order\Action\RefusePaidCartAction;
use PsCheckout\Core\PayPal\Order\Request\ValueObject\CreatePayPalOrderRequest;
use PsCheckout\Infrastructure\Action\AddProductToCartAction;
use PsCheckout\Infrastructure\Adapter\Context;
use PsCheckout\Infrastructure\Controller\AbstractFrontController;
use PsCheckout\Infrastructure\Repository\PayPalOrderRepository;
use PsCheckout\Module\Presentation\Translator;
use PsCheckout\Utility\Common\InputStreamUtility;
use Psr\Log\LoggerInterface;

/**
 * This controller receives ajax call to create a PayPal Order
 */
class Ps_CheckoutCreateModuleFrontController extends AbstractFrontController
{

    /**
     * @see FrontController::postProcess()
     */
    public function postProcess()
    {
        try {
            /** @var Context $context */
            $context = $this->module->getService(Context::class);

            /** @var Translator $translator */
            $translator = $this->module->getService(Translator::class);

            // BEGIN Express Checkout
            $requestData = [];

            /** @var InputStreamUtility $inputStreamUtility */
            $inputStreamUtility = $this->module->getService(InputStreamUtility::class);
            $bodyContent = $inputStreamUtility->getBodyContent();

            if (!empty($bodyContent)) {
                $requestData = json_decode($bodyContent, true);
            }

            $requestData['isExpressCheckout'] = (isset($requestData['isExpressCheckout']) && $requestData['isExpressCheckout']) || empty($this->context->cart->id_address_delivery);

            if (!empty($requestData['id_product']) && !empty($requestData['group'])) {
                $requestData['id_product_attribute'] = (int) Product::getIdProductAttributeByIdAttributes(
                    (int) $requestData['id_product'],
                    $requestData['group']
                );
            }

            $createPayPalOrderRequest = new CreatePayPalOrderRequest($requestData);

            if ($this->shouldCreateCart($createPayPalOrderRequest)) {
                $currentCart = $context->getCart();

                if ($currentCart && (int) $currentCart->id) {
                    // A paid cart must be refused before the product page changes it: the order of the first payment is created from the cart as it was paid.
                    /** @var RefusePaidCartAction $refusePaidCartAction */
                    $refusePaidCartAction = $this->module->getService(RefusePaidCartAction::class);
                    $refusePaidCartAction->execute((int) $currentCart->id);
                }

                try {
                    /** @var AddProductToCartAction $addProductToCartAction */
                    $addProductToCartAction = $this->module->getService(AddProductToCartAction::class);
                    $addProductToCartAction->execute($createPayPalOrderRequest);
                } catch (PsCheckoutException $exception) {
                    $this->exitWithResponse([
                        'status' => false,
                        'httpCode' => 400,
                        'body' => [
                            'error' => [
                                'message' => 'Failed to update cart quantity.',
                            ],
                        ],
                    ]);
                }
            }
            // END Express Checkout

            $cart = $context->getCart();

            if (!isset($cart->id)) {
                $this->exitWithResponse([
                    'httpCode' => 404,
                    'body' => 'Cart not found',
                ]);
            }

            $cartTotal = (float) $cart->getOrderTotal(true, \Cart::BOTH);

            if ($cartTotal <= 0) {
                throw new PsCheckoutException($translator->trans('Your shopping cart is empty.'), PsCheckoutException::CART_PRODUCT_MISSING);
            }

            // Validate PUI amount limits (5 EUR < amount < 2500 EUR)
            if ($createPayPalOrderRequest->getFundingSource() === 'pay_upon_invoice') {
                if ($cartTotal <= 5.00 || $cartTotal >= 2500.00) {
                    $this->exitWithResponse([
                        'status' => false,
                        'httpCode' => 400,
                        'body' => [
                            'error' => [
                                'message' => $translator->trans('The payment is not valid: the amount is not eligible.'),
                            ],
                        ],
                    ]);
                }
            }

            if ($createPayPalOrderRequest->isExpressCheckout() || empty($cart->id_address_delivery)) {
                /** @var PayPalOrderRepository $payPalOrderRepository */
                $payPalOrderRepository = $this->module->getService(PayPalOrderRepository::class);

                $payPalOrder = $payPalOrderRepository->getOneByCartId((int) $cart->id);

                if ($payPalOrder && $payPalOrder->isReusableForExpressCheckout()) {
                    // The reused PayPal order skips CreatePayPalOrderAction: a paid cart must be refused here too.
                    /** @var RefusePaidCartAction $refusePaidCartAction */
                    $refusePaidCartAction = $this->module->getService(RefusePaidCartAction::class);
                    $refusePaidCartAction->execute((int) $cart->id);

                    $this->exitWithResponse([
                        'status' => true,
                        'httpCode' => 200,
                        'body' => [
                            'orderID' => $payPalOrder->getId(),
                        ],
                        'exceptionCode' => null,
                        'exceptionMessage' => null,
                    ]);
                }
            }

            /** @var CreatePayPalOrderAction $createPayPalOrderAction */
            $createPayPalOrderAction = $this->module->getService(CreatePayPalOrderAction::class);
            $createPayPalOrderAction->execute((int) $cart->id, $createPayPalOrderRequest);

            /** @var PayPalOrderRepository $payPalOrderRepository */
            $payPalOrderRepository = $this->module->getService(PayPalOrderRepository::class);
            $payPalOrder = $payPalOrderRepository->getOneByCartId((int) $cart->id);

            if (!$payPalOrder) {
                $this->exitWithResponse([
                    'httpCode' => 404,
                    'body' => 'PayPal order not found',
                ]);
            }

            $this->exitWithResponse([
                'status' => true,
                'httpCode' => 200,
                'body' => [
                    'orderID' => $payPalOrder->getId(),
                ],
                'exceptionCode' => null,
                'exceptionMessage' => null,
            ]);
        } catch (Exception $exception) {
            $previous = $exception->getPrevious();
            $exceptionHandler = $this->module->getService(OrderCreationExceptionHandler::class);
            $fundingSource = $createPayPalOrderRequest ? $createPayPalOrderRequest->getFundingSource() : null;
            $exceptionToHandle = ($previous instanceof PayPalException) ? $previous : $exception;
            $this->exitWithResponse($exceptionHandler->handleOrderCreateException($exceptionToHandle, $fundingSource));
        } catch (Throwable $exception) {
            $this->module->getService(LoggerInterface::class)->error(
                'CreateController - Throwable',
                ['exception' => $exception]
            );
            $this->exitWithResponse([
                'status' => false,
                'httpCode' => 500,
                'body' => [
                    'error' => [
                        'message' => 'An error occurred while creating the PayPal order.',
                        'code' => PsCheckoutException::UNKNOWN,
                    ],
                ],
            ]);
        }
    }

    /**
     * @param CreatePayPalOrderRequest $checkoutRequest
     *
     * @return bool
     */
    private function shouldCreateCart(CreatePayPalOrderRequest $checkoutRequest): bool
    {
        return $checkoutRequest->getQuantityWanted() !== null
            || $checkoutRequest->getIdProduct() !== null
            || $checkoutRequest->getIdProductAttribute() !== null
            || $checkoutRequest->getIdCustomization() !== null;
    }
}
