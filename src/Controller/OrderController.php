<?php

namespace App\Controller;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * LEGACY CONTROLLER - Este código tiene múltiples problemas de diseño:
 *
 * ❌ PROBLEMAS:
 * 1. Controller monolítico: Toda la lógica de negocio está aquí (400+ líneas)
 * 2. Sin Services: No hay separación de responsabilidades
 * 3. Cálculos hardcoded: Impuestos, envíos, descuentos codificados directamente
 * 4. Sin validación apropiada: Validaciones básicas mezcladas con lógica
 * 5. Código duplicado: Mismos cálculos repetidos en varios métodos
 * 6. Difícil de testear: Imposible testear lógica sin levantar el controller
 * 7. Sin inyección de dependencias apropiada: Solo EntityManager
 * 8. Sin manejo de errores consistente
 * 9. Sin DTOs: Trabajamos directamente con arrays del Request
 * 10. Sin estrategias: Las reglas de negocio están esparcidas
 */
#[Route('/api/orders')]
class OrderController extends AbstractController
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    /**
     * ❌ PROBLEMA: Este método hace DEMASIADO
     * - Valida inputs
     * - Busca entidades en la BD
     * - Calcula precios
     * - Calcula impuestos (hardcoded 21%)
     * - Calcula envío (hardcoded según país)
     * - Aplica descuentos (hardcoded 10% si +10 items)
     * - Actualiza stock
     * - Persiste todo
     * - Formatea respuesta
     *
     * TODO esto debería estar en Services separados
     */
    #[Route('', name: 'create_order', methods: ['POST'])]
    public function createOrder(Request $request): JsonResponse
    {
        // ❌ PROBLEMA: Validación manual básica, sin usar Symfony Validator
        $data = json_decode($request->getContent(), true);

        if (!isset($data['user_id'])) {
            return new JsonResponse(['error' => 'user_id is required'], Response::HTTP_BAD_REQUEST);
        }

        if (!isset($data['items']) || !is_array($data['items']) || empty($data['items'])) {
            return new JsonResponse(['error' => 'items array is required'], Response::HTTP_BAD_REQUEST);
        }

        if (!isset($data['shipping_type'])) {
            return new JsonResponse(['error' => 'shipping_type is required'], Response::HTTP_BAD_REQUEST);
        }

        // ❌ PROBLEMA: Query directo desde el controller
        $user = $this->entityManager->getRepository(User::class)->find($data['user_id']);
        if (!$user) {
            return new JsonResponse(['error' => 'User not found'], Response::HTTP_NOT_FOUND);
        }

        // ❌ PROBLEMA: Lógica de negocio mezclada con lógica de persistencia
        $order = new Order();
        $order->setUser($user);

        $subtotal = 0;
        $totalItems = 0;

        // ❌ PROBLEMA: Procesamiento de items con lógica compleja en el controller
        foreach ($data['items'] as $itemData) {
            if (!isset($itemData['product_id']) || !isset($itemData['quantity'])) {
                return new JsonResponse(
                    ['error' => 'Each item must have product_id and quantity'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            $productId = $itemData['product_id'];
            $quantity = $itemData['quantity'];

            if ($quantity <= 0) {
                return new JsonResponse(
                    ['error' => 'Quantity must be greater than 0'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            // ❌ PROBLEMA: Query dentro de un loop (N+1 problem)
            $product = $this->entityManager->getRepository(Product::class)->find($productId);
            if (!$product) {
                return new JsonResponse(
                    ['error' => "Product {$productId} not found"],
                    Response::HTTP_NOT_FOUND
                );
            }

            // ❌ PROBLEMA: Validación de stock mezclada aquí
            if ($product->getStock() < $quantity) {
                return new JsonResponse(
                    ['error' => "Insufficient stock for product {$product->getName()}"],
                    Response::HTTP_BAD_REQUEST
                );
            }

            // ❌ PROBLEMA: Cálculos hardcoded, sin Service
            $price = (float) $product->getPrice();
            $itemTotal = $price * $quantity;

            $orderItem = new OrderItem();
            $orderItem->setProduct($product);
            $orderItem->setQuantity($quantity);
            $orderItem->setPrice(number_format($price, 2, '.', ''));
            $orderItem->setTotal(number_format($itemTotal, 2, '.', ''));

            $order->addItem($orderItem);

            $subtotal += $itemTotal;
            $totalItems += $quantity;

            // ❌ PROBLEMA: Actualización de stock en el controller
            $product->setStock($product->getStock() - $quantity);
            $this->entityManager->persist($product);
        }

        // ❌ PROBLEMA: Lógica de descuentos hardcoded
        // Si hay más de 10 items, aplicamos 10% de descuento
        if ($totalItems > 10) {
            $discount = $subtotal * 0.10; // 10% descuento
            $subtotal = $subtotal - $discount;
        }

        $order->setSubtotal(number_format($subtotal, 2, '.', ''));

        // ❌ PROBLEMA: Cálculo de impuestos hardcoded (21%)
        // Esto debería estar en un TaxService con estrategias por país
        $taxRate = 0.21; // 21% IVA
        $tax = $subtotal * $taxRate;
        $order->setTax(number_format($tax, 2, '.', ''));

        // ❌ PROBLEMA: Cálculo de envío hardcoded según país
        // Esto debería estar en un ShippingService con estrategias
        $shippingCost = 0;
        $userCountry = $user->getCountry();
        $shippingType = $data['shipping_type'];

        // ❌ PROBLEMA: Múltiples condiciones anidadas, difícil de mantener
        if ($shippingType === 'standard') {
            if ($userCountry === 'ES') {
                $shippingCost = 5; // 5€ envío estándar nacional
            } elseif ($userCountry === 'FR' || $userCountry === 'PT' || $userCountry === 'IT') {
                $shippingCost = 10; // 10€ envío estándar europeo
            } else {
                $shippingCost = 25; // 25€ envío estándar internacional
            }
        } elseif ($shippingType === 'express') {
            if ($userCountry === 'ES') {
                $shippingCost = 15; // 15€ envío express nacional
            } elseif ($userCountry === 'FR' || $userCountry === 'PT' || $userCountry === 'IT') {
                $shippingCost = 25; // 25€ envío express europeo
            } else {
                $shippingCost = 50; // 50€ envío express internacional
            }
        } else {
            return new JsonResponse(
                ['error' => 'Invalid shipping_type. Use: standard or express'],
                Response::HTTP_BAD_REQUEST
            );
        }

        $order->setShipping(number_format($shippingCost, 2, '.', ''));

        // ❌ PROBLEMA: Cálculo final también hardcoded
        $total = $subtotal + $tax + $shippingCost;
        $order->setTotal(number_format($total, 2, '.', ''));

        // ❌ PROBLEMA: Persistencia mezclada con lógica
        $this->entityManager->persist($order);
        $this->entityManager->flush();

        // ❌ PROBLEMA: Formateo de respuesta manual, sin usar Serializer
        return new JsonResponse([
            'id' => $order->getId(),
            'user' => [
                'id' => $user->getId(),
                'name' => $user->getName(),
                'email' => $user->getEmail(),
            ],
            'items' => array_map(function (OrderItem $item) {
                return [
                    'product_id' => $item->getProduct()->getId(),
                    'product_name' => $item->getProduct()->getName(),
                    'quantity' => $item->getQuantity(),
                    'price' => $item->getPrice(),
                    'total' => $item->getTotal(),
                ];
            }, $order->getItems()->toArray()),
            'subtotal' => $order->getSubtotal(),
            'tax' => $order->getTax(),
            'shipping' => $order->getShipping(),
            'total' => $order->getTotal(),
            'status' => $order->getStatus(),
            'created_at' => $order->getCreatedAt()->format('Y-m-d H:i:s'),
        ], Response::HTTP_CREATED);
    }

    /**
     * ❌ PROBLEMA: Este método duplica lógica de formateo del método anterior
     * Deberíamos tener un Transformer/Serializer reutilizable
     */
    #[Route('/{id}', name: 'get_order', methods: ['GET'])]
    public function getOrder(int $id): JsonResponse
    {
        // ❌ PROBLEMA: Query directo desde controller, sin Repository pattern apropiado
        $order = $this->entityManager->getRepository(Order::class)->find($id);

        if (!$order) {
            return new JsonResponse(['error' => 'Order not found'], Response::HTTP_NOT_FOUND);
        }

        $user = $order->getUser();

        // ❌ PROBLEMA: Código duplicado de formateo (DRY violation)
        return new JsonResponse([
            'id' => $order->getId(),
            'user' => [
                'id' => $user->getId(),
                'name' => $user->getName(),
                'email' => $user->getEmail(),
                'country' => $user->getCountry(),
            ],
            'items' => array_map(function (OrderItem $item) {
                return [
                    'id' => $item->getId(),
                    'product_id' => $item->getProduct()->getId(),
                    'product_name' => $item->getProduct()->getName(),
                    'quantity' => $item->getQuantity(),
                    'price' => $item->getPrice(),
                    'total' => $item->getTotal(),
                ];
            }, $order->getItems()->toArray()),
            'subtotal' => $order->getSubtotal(),
            'tax' => $order->getTax(),
            'shipping' => $order->getShipping(),
            'total' => $order->getTotal(),
            'status' => $order->getStatus(),
            'created_at' => $order->getCreatedAt()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * ❌ PROBLEMA: Lógica de cancelación con restauración de stock en el controller
     * Debería estar en un OrderService o usar el patrón Command
     */
    #[Route('/{id}/cancel', name: 'cancel_order', methods: ['POST'])]
    public function cancelOrder(int $id): JsonResponse
    {
        // ❌ PROBLEMA: Query directo, sin Repository apropiado
        $order = $this->entityManager->getRepository(Order::class)->find($id);

        if (!$order) {
            return new JsonResponse(['error' => 'Order not found'], Response::HTTP_NOT_FOUND);
        }

        // ❌ PROBLEMA: Validación de estado hardcoded
        if ($order->getStatus() === 'cancelled') {
            return new JsonResponse(
                ['error' => 'Order is already cancelled'],
                Response::HTTP_BAD_REQUEST
            );
        }

        if ($order->getStatus() === 'shipped' || $order->getStatus() === 'delivered') {
            return new JsonResponse(
                ['error' => 'Cannot cancel order that is already shipped or delivered'],
                Response::HTTP_BAD_REQUEST
            );
        }

        // ❌ PROBLEMA: Lógica de restauración de stock en el controller
        // Esto debería estar en un Service dedicado
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            $product->setStock($product->getStock() + $item->getQuantity());
            $this->entityManager->persist($product);
        }

        $order->setStatus('cancelled');
        $this->entityManager->persist($order);
        $this->entityManager->flush();

        // ❌ PROBLEMA: Más código duplicado de formateo
        $user = $order->getUser();
        return new JsonResponse([
            'id' => $order->getId(),
            'user' => [
                'id' => $user->getId(),
                'name' => $user->getName(),
                'email' => $user->getEmail(),
            ],
            'subtotal' => $order->getSubtotal(),
            'tax' => $order->getTax(),
            'shipping' => $order->getShipping(),
            'total' => $order->getTotal(),
            'status' => $order->getStatus(),
            'created_at' => $order->getCreatedAt()->format('Y-m-d H:i:s'),
            'message' => 'Order cancelled successfully and stock restored',
        ]);
    }
}

/**
 * RESUMEN DE PROBLEMAS EN ESTE CÓDIGO LEGACY:
 *
 * 1. ❌ SINGLE RESPONSIBILITY VIOLATION: El controller hace TODO
 * 2. ❌ NO HAY SERVICES: Toda la lógica está acoplada al controller
 * 3. ❌ CÁLCULOS HARDCODED: Impuestos (21%), envíos, descuentos (10%)
 * 4. ❌ CÓDIGO DUPLICADO: Formateo de respuestas repetido 3 veces
 * 5. ❌ SIN VALIDACIÓN APROPIADA: No usa Symfony Validator
 * 6. ❌ SIN DTOs: Trabaja directamente con arrays
 * 7. ❌ DIFÍCIL DE TESTEAR: Imposible testear lógica sin el controller completo
 * 8. ❌ N+1 QUERIES: Busca productos en un loop
 * 9. ❌ SIN ESTRATEGIAS: Lógica de envío/impuestos en if/else anidados
 * 10. ❌ MEZCLA PERSISTENCIA Y LÓGICA: Todo en el mismo lugar
 *
 * En las siguientes fases del libro, refactorizaremos este código para:
 * - Fase 01: Añadir tests de caracterización
 * - Fase 02: Extraer Services (PricingService, ShippingService, etc.)
 * - Fase 03: Aplicar patrones (Strategy, Repository, Observer)
 * - Fase 04: Implementar Clean Architecture con DI apropiada
 * - Fase 05: Código limpio, profesional y mantenible
 */
