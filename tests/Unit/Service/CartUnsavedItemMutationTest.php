<?php

declare(strict_types=1);

namespace App\Carting\Tests\Unit\Service;

use App\Carting\Entity\Cart;
use App\Carting\Entity\CartItem;
use App\Carting\RepositoryInterface\CartRepositoryInterface;
use App\Carting\Service\CartLifecycleGuardService;
use App\Carting\Service\CartMutationService;
use App\Carting\Service\CartSummaryService;
use App\Carting\Service\CartTokenService;
use App\Carting\ServiceInterface\CartOfferProviderInterface;
use App\Carting\Snapshot\CartOfferSnapshot;
use PHPUnit\Framework\TestCase;

final class CartUnsavedItemMutationTest extends TestCase
{
    public function testZeroIdDoesNotMutateAnUnsavedItem(): void
    {
        $cart = new Cart('token', 'USD');
        $item = new CartItem('offer-1', 'Offer 1', 1000, 'USD', 2);
        $cart->addItem($item);
        $repository = $this->repository(0);
        $service = $this->service($repository);

        $updated = $service->updateItemQuantity($cart, 0, 9);
        $removed = $service->removeItem($cart, 0);

        self::assertFalse($updated->changed);
        self::assertSame('Cart item was not found.', $updated->message);
        self::assertFalse($removed->changed);
        self::assertSame('Cart item was not found.', $removed->message);
        self::assertSame(2, $item->getQuantity());
        self::assertTrue($cart->getItems()->contains($item));
    }

    public function testPersistedItemIdUpdatesQuantityAndSavesOnce(): void
    {
        $cart = new Cart('token', 'USD');
        $item = new CartItem('offer-1', 'Offer 1', 1000, 'USD', 2);
        $cart->addItem($item);
        $id = new \ReflectionProperty(CartItem::class, 'id');
        $id->setValue($item, 7);
        $repository = $this->repository(1);
        $service = $this->service($repository);

        $updated = $service->updateItemQuantity($cart, 7, 4);

        self::assertTrue($updated->changed);
        self::assertSame(4, $item->getQuantity());
        self::assertSame($cart, $item->getCart());
    }

    public function testInactiveCartAddDoesNotSaveOrChangeItems(): void
    {
        $cart = new Cart('token', 'USD');
        $item = new CartItem('offer-1', 'Offer 1', 1000, 'USD', 2);
        $cart->addItem($item);
        $cart->markMerged();
        $repository = $this->repository(0);
        $service = $this->service($repository);

        try {
            $service->addItem($cart, 'offer-2', 1);
            self::fail('Expected an inactive cart to reject item addition.');
        } catch (\LogicException $exception) {
            self::assertStringContainsString('merged', $exception->getMessage());
        }

        self::assertCount(1, $cart->getItems());
        self::assertSame(2, $item->getQuantity());
        self::assertSame('merged', $cart->getStatus()->value);
    }

    private function service(CartRepositoryInterface $repository): CartMutationService
    {
        return new CartMutationService(
            $repository,
            new CartTokenService(),
            new CartSummaryService(),
            new CartLifecycleGuardService(),
            new class implements CartOfferProviderInterface {
                public function provideOfferSnapshot(string $offerReference, int $quantity): CartOfferSnapshot
                {
                    return new CartOfferSnapshot($offerReference, 'Offer', 1000, 'USD');
                }
            },
        );
    }

    private function repository(int $saves): CartRepositoryInterface
    {
        $repository = $this->createMock(CartRepositoryInterface::class);
        $repository->expects(self::exactly($saves))->method('save');

        return $repository;
    }
}
