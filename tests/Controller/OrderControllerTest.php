<?php

namespace App\Tests\Controller;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests funcionales para el OrderController LEGACY
 *
 * Estos tests verifican que el código legacy funciona correctamente.
 * En la Fase 01 del libro, añadiremos más tests de caracterización.
 */
class OrderControllerTest extends WebTestCase
{
    private $client;
    private EntityManagerInterface $entityManager;
    private User $testUser;
    private Product $testProduct1;
    private Product $testProduct2;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        // Limpiar la base de datos antes de cada test
        $this->cleanDatabase();

        // Crear datos de prueba
        $this->createTestData();
    }

    private function cleanDatabase(): void
    {
        // Limpiar en orden debido a las foreign keys
        $this->entityManager->createQuery('DELETE FROM App\Entity\OrderItem')->execute();
        $this->entityManager->createQuery('DELETE FROM App\Entity\Order')->execute();
        $this->entityManager->createQuery('DELETE FROM App\Entity\Product')->execute();
        $this->entityManager->createQuery('DELETE FROM App\Entity\User')->execute();
    }

    private function createTestData(): void
    {
        // Crear usuario de prueba
        $this->testUser = new User();
        $this->testUser->setEmail('test@example.com');
        $this->testUser->setName('Test User');
        $this->testUser->setCountry('ES');
        $this->entityManager->persist($this->testUser);

        // Crear productos de prueba
        $this->testProduct1 = new Product();
        $this->testProduct1->setName('Product 1');
        $this->testProduct1->setPrice('10.00');
        $this->testProduct1->setStock(100);
        $this->testProduct1->setCategory('Electronics');
        $this->entityManager->persist($this->testProduct1);

        $this->testProduct2 = new Product();
        $this->testProduct2->setName('Product 2');
        $this->testProduct2->setPrice('20.00');
        $this->testProduct2->setStock(50);
        $this->testProduct2->setCategory('Books');
        $this->entityManager->persist($this->testProduct2);

        $this->entityManager->flush();
    }

    /**
     * Test 1: Crear un pedido exitosamente
     */
    public function testCreateOrderSuccessfully(): void
    {
        $orderData = [
            'user_id' => $this->testUser->getId(),
            'shipping_type' => 'standard',
            'items' => [
                [
                    'product_id' => $this->testProduct1->getId(),
                    'quantity' => 2,
                ],
                [
                    'product_id' => $this->testProduct2->getId(),
                    'quantity' => 1,
                ],
            ],
        ];

        $this->client->request(
            'POST',
            '/api/orders',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($orderData)
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $responseData = json_decode($this->client->getResponse()->getContent(), true);

        // Verificar que se creó el pedido
        $this->assertArrayHasKey('id', $responseData);
        $this->assertArrayHasKey('total', $responseData);
        $this->assertArrayHasKey('status', $responseData);
        $this->assertEquals('pending', $responseData['status']);

        // Verificar cálculos (2 * 10 + 1 * 20 = 40)
        $expectedSubtotal = 40.00;
        $expectedTax = $expectedSubtotal * 0.21; // 21% IVA
        $expectedShipping = 5.00; // España standard
        $expectedTotal = $expectedSubtotal + $expectedTax + $expectedShipping;

        $this->assertEquals(number_format($expectedSubtotal, 2), $responseData['subtotal']);
        $this->assertEquals(number_format($expectedTax, 2), $responseData['tax']);
        $this->assertEquals(number_format($expectedShipping, 2), $responseData['shipping']);
        $this->assertEquals(number_format($expectedTotal, 2), $responseData['total']);

        // Verificar que se actualizó el stock
        $this->entityManager->refresh($this->testProduct1);
        $this->entityManager->refresh($this->testProduct2);
        $this->assertEquals(98, $this->testProduct1->getStock());
        $this->assertEquals(49, $this->testProduct2->getStock());
    }

    /**
     * Test 2: Error cuando falta user_id
     */
    public function testCreateOrderWithoutUserId(): void
    {
        $orderData = [
            'shipping_type' => 'standard',
            'items' => [
                [
                    'product_id' => $this->testProduct1->getId(),
                    'quantity' => 1,
                ],
            ],
        ];

        $this->client->request(
            'POST',
            '/api/orders',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($orderData)
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $responseData = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('error', $responseData);
        $this->assertEquals('user_id is required', $responseData['error']);
    }

    /**
     * Test 3: Error cuando no hay suficiente stock
     */
    public function testCreateOrderWithInsufficientStock(): void
    {
        $orderData = [
            'user_id' => $this->testUser->getId(),
            'shipping_type' => 'standard',
            'items' => [
                [
                    'product_id' => $this->testProduct1->getId(),
                    'quantity' => 200, // Más de lo disponible (stock: 100)
                ],
            ],
        ];

        $this->client->request(
            'POST',
            '/api/orders',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($orderData)
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $responseData = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('error', $responseData);
        $this->assertStringContainsString('Insufficient stock', $responseData['error']);
    }

    /**
     * Test 4: Obtener un pedido existente
     */
    public function testGetOrderSuccessfully(): void
    {
        // Primero creamos un pedido
        $order = new Order();
        $order->setUser($this->testUser);
        $order->setSubtotal('40.00');
        $order->setTax('8.40');
        $order->setShipping('5.00');
        $order->setTotal('53.40');

        $orderItem = new OrderItem();
        $orderItem->setProduct($this->testProduct1);
        $orderItem->setQuantity(2);
        $orderItem->setPrice('10.00');
        $orderItem->setTotal('20.00');
        $order->addItem($orderItem);

        $this->entityManager->persist($order);
        $this->entityManager->flush();

        // Ahora lo obtenemos via API
        $this->client->request('GET', '/api/orders/' . $order->getId());

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);

        $responseData = json_decode($this->client->getResponse()->getContent(), true);

        $this->assertEquals($order->getId(), $responseData['id']);
        $this->assertEquals('40.00', $responseData['subtotal']);
        $this->assertEquals('8.40', $responseData['tax']);
        $this->assertEquals('5.00', $responseData['shipping']);
        $this->assertEquals('53.40', $responseData['total']);
        $this->assertEquals('pending', $responseData['status']);
    }

    /**
     * Test 5: Cancelar un pedido exitosamente
     */
    public function testCancelOrderSuccessfully(): void
    {
        // Crear un pedido primero
        $order = new Order();
        $order->setUser($this->testUser);
        $order->setSubtotal('20.00');
        $order->setTax('4.20');
        $order->setShipping('5.00');
        $order->setTotal('29.20');

        $orderItem = new OrderItem();
        $orderItem->setProduct($this->testProduct1);
        $orderItem->setQuantity(2);
        $orderItem->setPrice('10.00');
        $orderItem->setTotal('20.00');
        $order->addItem($orderItem);

        $this->entityManager->persist($order);
        $this->entityManager->flush();

        // Guardar stock inicial
        $initialStock = $this->testProduct1->getStock();

        // Cancelar el pedido
        $this->client->request('POST', '/api/orders/' . $order->getId() . '/cancel');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);

        $responseData = json_decode($this->client->getResponse()->getContent(), true);

        $this->assertEquals('cancelled', $responseData['status']);
        $this->assertArrayHasKey('message', $responseData);

        // Verificar que se restauró el stock
        $this->entityManager->refresh($this->testProduct1);
        $this->assertEquals($initialStock + 2, $this->testProduct1->getStock());
    }

    /**
     * Test 6: Error al cancelar pedido ya cancelado
     */
    public function testCannotCancelAlreadyCancelledOrder(): void
    {
        // Crear un pedido cancelado
        $order = new Order();
        $order->setUser($this->testUser);
        $order->setSubtotal('20.00');
        $order->setTax('4.20');
        $order->setShipping('5.00');
        $order->setTotal('29.20');
        $order->setStatus('cancelled'); // Ya está cancelado

        $this->entityManager->persist($order);
        $this->entityManager->flush();

        // Intentar cancelar de nuevo
        $this->client->request('POST', '/api/orders/' . $order->getId() . '/cancel');

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $responseData = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('error', $responseData);
        $this->assertEquals('Order is already cancelled', $responseData['error']);
    }

    /**
     * Test 7: Aplicar descuento por volumen (más de 10 items)
     */
    public function testVolumeDiscountApplied(): void
    {
        $orderData = [
            'user_id' => $this->testUser->getId(),
            'shipping_type' => 'standard',
            'items' => [
                [
                    'product_id' => $this->testProduct1->getId(),
                    'quantity' => 11, // Más de 10 items = 10% descuento
                ],
            ],
        ];

        $this->client->request(
            'POST',
            '/api/orders',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($orderData)
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $responseData = json_decode($this->client->getResponse()->getContent(), true);

        // Subtotal original: 11 * 10 = 110
        // Con 10% descuento: 110 - 11 = 99
        $expectedSubtotal = 99.00;

        $this->assertEquals(number_format($expectedSubtotal, 2), $responseData['subtotal']);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->entityManager->close();
    }
}
