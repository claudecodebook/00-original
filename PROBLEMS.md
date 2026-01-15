# 🚨 Catálogo de Problemas del Código Legacy

Este documento detalla todos los problemas identificados en el código legacy de la Fase 00. Cada problema incluye:
- 📍 Ubicación exacta en el código
- ❌ Descripción del problema
- 💡 Cómo debería resolverse (en fases futuras)

---

## 1. Controller Monolítico (God Object)

### 📍 Ubicación
`src/Controller/OrderController.php` - Todo el archivo (430+ líneas)

### ❌ Problema
El controller hace DEMASIADO:
- Validación de inputs
- Queries a la base de datos
- Lógica de negocio (cálculos, descuentos, impuestos)
- Actualización de stock
- Persistencia de datos
- Formateo de respuestas

### 💡 Solución (Fases futuras)
- **Fase 02**: Extraer Services (OrderService, PricingService, ShippingService)
- **Fase 03**: Aplicar Repository Pattern
- **Fase 04**: Clean Architecture con casos de uso

### 📊 Impacto
- ⚠️ **Mantenibilidad**: CRÍTICO
- ⚠️ **Testabilidad**: CRÍTICO
- ⚠️ **Reusabilidad**: ALTO

---

## 2. Cálculos Hardcoded

### 📍 Ubicación
`src/Controller/OrderController.php:161-165` - Cálculo de impuestos
```php
$taxRate = 0.21; // 21% IVA
$tax = $subtotal * $taxRate;
```

`src/Controller/OrderController.php:168-195` - Cálculo de envío
```php
if ($shippingType === 'standard') {
    if ($userCountry === 'ES') {
        $shippingCost = 5;
    } elseif ($userCountry === 'FR' || ...) {
        $shippingCost = 10;
    } // ...
}
```

`src/Controller/OrderController.php:147-151` - Descuentos
```php
if ($totalItems > 10) {
    $discount = $subtotal * 0.10; // 10% descuento
    $subtotal = $subtotal - $discount;
}
```

### ❌ Problema
Las reglas de negocio están codificadas directamente:
- **Impuesto fijo**: 21% (¿Y si cambia? ¿Y otros países?)
- **Envíos fijos**: 5€, 10€, 25€, etc. (No es configurable)
- **Descuento fijo**: 10% a partir de 10 items (No hay flexibilidad)

### 💡 Solución (Fases futuras)
- **Fase 02**: Crear TaxCalculatorService, ShippingCalculatorService
- **Fase 03**: Implementar Strategy Pattern para diferentes cálculos
- **Fase 04**: Configuración externa (YAML/DB) para reglas de negocio

### 📊 Impacto
- ⚠️ **Flexibilidad**: CRÍTICO
- ⚠️ **Mantenibilidad**: ALTO
- ⚠️ **Escalabilidad**: ALTO

---

## 3. Sin Validación Apropiada

### 📍 Ubicación
`src/Controller/OrderController.php:62-76` - Validación manual
```php
if (!isset($data['user_id'])) {
    return new JsonResponse(['error' => 'user_id is required'], 400);
}
if (!isset($data['items']) || !is_array($data['items']) || empty($data['items'])) {
    return new JsonResponse(['error' => 'items array is required'], 400);
}
```

### ❌ Problema
- Validación manual con múltiples `if` statements
- No usa Symfony Validator
- No hay DTOs (Data Transfer Objects)
- Mensajes de error inconsistentes
- No valida tipos de datos apropiadamente

### 💡 Solución (Fases futuras)
- **Fase 02**: Crear DTOs (CreateOrderRequest, OrderItemDTO)
- **Fase 03**: Usar Symfony Validator con constraints
- **Fase 04**: Request objects con validación automática

### 📊 Impacto
- ⚠️ **Mantenibilidad**: ALTO
- ⚠️ **Seguridad**: MEDIO
- ⚠️ **Consistencia**: ALTO

---

## 4. Código Duplicado (DRY Violation)

### 📍 Ubicación
`src/Controller/OrderController.php:214-235` - Formateo en createOrder
`src/Controller/OrderController.php:255-275` - Formateo en getOrder
`src/Controller/OrderController.php:341-356` - Formateo en cancelOrder

### ❌ Problema
El código para formatear la respuesta JSON está duplicado en 3 métodos:
```php
return new JsonResponse([
    'id' => $order->getId(),
    'user' => [
        'id' => $user->getId(),
        'name' => $user->getName(),
        // ... repetido 3 veces
    ],
    // ...
]);
```

### 💡 Solución (Fases futuras)
- **Fase 02**: Crear OrderTransformer o usar Serializer de Symfony
- **Fase 03**: Implementar patrón Transformer/Presenter
- **Fase 04**: Usar grupos de serialización de Symfony

### 📊 Impacto
- ⚠️ **Mantenibilidad**: ALTO
- ⚠️ **Consistencia**: MEDIO

---

## 5. N+1 Query Problem

### 📍 Ubicación
`src/Controller/OrderController.php:95-113`
```php
foreach ($data['items'] as $itemData) {
    // ...
    $product = $this->entityManager->getRepository(Product::class)->find($productId);
    // Query ejecutado dentro de un loop
}
```

### ❌ Problema
- Se ejecuta una query por cada item del pedido
- Si hay 10 items, se ejecutan 10 queries separadas
- Muy ineficiente con pedidos grandes

### 💡 Solución (Fases futuras)
- **Fase 02**: Pre-cargar todos los productos con un solo query
- **Fase 03**: Usar Repository con método findByIds()
- **Fase 04**: Implementar batch loading

### 📊 Impacto
- ⚠️ **Performance**: CRÍTICO
- ⚠️ **Escalabilidad**: CRÍTICO

---

## 6. Sin Separación de Responsabilidades

### 📍 Ubicación
`src/Controller/OrderController.php:131-134`
```php
// Actualización de stock en el controller
$product->setStock($product->getStock() - $quantity);
$this->entityManager->persist($product);
```

### ❌ Problema
El controller se encarga de:
- Lógica de negocio (descuentos, impuestos)
- Persistencia (EntityManager directo)
- Validaciones
- Actualización de stock
- Formateo de respuestas

### 💡 Solución (Fases futuras)
- **Fase 02**: StockService para gestión de inventario
- **Fase 03**: OrderService para orquestación
- **Fase 04**: Commands/Handlers con responsabilidades claras

### 📊 Impacto
- ⚠️ **Testabilidad**: CRÍTICO
- ⚠️ **Mantenibilidad**: CRÍTICO
- ⚠️ **Reusabilidad**: ALTO

---

## 7. Sin Strategy Pattern

### 📍 Ubicación
`src/Controller/OrderController.php:168-195` - If/else anidados
```php
if ($shippingType === 'standard') {
    if ($userCountry === 'ES') {
        $shippingCost = 5;
    } elseif ($userCountry === 'FR' || $userCountry === 'PT') {
        $shippingCost = 10;
    } else {
        $shippingCost = 25;
    }
} elseif ($shippingType === 'express') {
    // Más if/else anidados...
}
```

### ❌ Problema
- Lógica compleja con múltiples condiciones anidadas
- Difícil de mantener y extender
- Viola Open/Closed Principle
- No se pueden añadir nuevos tipos de envío fácilmente

### 💡 Solución (Fases futuras)
- **Fase 03**: Implementar Strategy Pattern
  - `ShippingStrategyInterface`
  - `StandardShippingStrategy`
  - `ExpressShippingStrategy`
  - `InternationalShippingStrategy`

### 📊 Impacto
- ⚠️ **Extensibilidad**: CRÍTICO
- ⚠️ **Mantenibilidad**: ALTO
- ⚠️ **Legibilidad**: MEDIO

---

## 8. Sin Manejo de Transacciones

### 📍 Ubicación
`src/Controller/OrderController.php:207-209`
```php
$this->entityManager->persist($order);
$this->entityManager->flush();
```

### ❌ Problema
- No hay manejo explícito de transacciones
- Si falla la persistencia de un item, el pedido queda inconsistente
- No hay rollback en caso de error

### 💡 Solución (Fases futuras)
- **Fase 02**: Envolver operaciones en transacciones
- **Fase 03**: Usar Unit of Work pattern apropiadamente
- **Fase 04**: Command pattern con transaccionalidad

### 📊 Impacto
- ⚠️ **Integridad de datos**: CRÍTICO
- ⚠️ **Confiabilidad**: ALTO

---

## 9. Sin Eventos/Observers

### 📍 Ubicación
`src/Controller/OrderController.php:207-209` - Después de crear orden

### ❌ Problema
Cuando se crea o cancela un pedido, podrían necesitarse acciones adicionales:
- Enviar email de confirmación
- Notificar a sistemas externos
- Actualizar analytics
- Registrar en logs

Actualmente no hay forma extensible de hacer esto.

### 💡 Solución (Fases futuras)
- **Fase 03**: Implementar Observer Pattern
  - `OrderCreatedEvent`
  - `OrderCancelledEvent`
  - Event listeners para email, notificaciones, etc.
- **Fase 04**: Usar EventDispatcher de Symfony

### 📊 Impacto
- ⚠️ **Extensibilidad**: ALTO
- ⚠️ **Mantenibilidad**: MEDIO

---

## 10. Sin Testing Apropiado

### 📍 Ubicación
`tests/Controller/OrderControllerTest.php`

### ❌ Problema
- Solo hay tests funcionales (end-to-end)
- No hay tests unitarios de lógica de negocio
- No se puede testear la lógica sin levantar el controller
- Tests lentos (requieren BD)

### 💡 Solución (Fases futuras)
- **Fase 01**: Añadir tests de caracterización
- **Fase 02**: Tests unitarios de Services
- **Fase 03**: Tests con mocks y doubles
- **Fase 04**: Arquitectura testeable por capas

### 📊 Impacto
- ⚠️ **Testabilidad**: CRÍTICO
- ⚠️ **Confianza**: ALTO
- ⚠️ **Velocidad de desarrollo**: ALTO

---

## Resumen de Impactos

| Problema | Mantenibilidad | Testabilidad | Performance | Extensibilidad |
|----------|----------------|--------------|-------------|----------------|
| Controller Monolítico | 🔴 CRÍTICO | 🔴 CRÍTICO | 🟡 MEDIO | 🔴 ALTO |
| Cálculos Hardcoded | 🔴 ALTO | 🟡 MEDIO | ⚪ BAJO | 🔴 CRÍTICO |
| Sin Validación | 🔴 ALTO | 🟡 MEDIO | ⚪ BAJO | 🟡 MEDIO |
| Código Duplicado | 🔴 ALTO | 🟡 MEDIO | ⚪ BAJO | 🟡 MEDIO |
| N+1 Queries | 🟡 MEDIO | ⚪ BAJO | 🔴 CRÍTICO | 🔴 CRÍTICO |
| Sin Separación | 🔴 CRÍTICO | 🔴 CRÍTICO | 🟡 MEDIO | 🔴 ALTO |
| Sin Strategy | 🔴 ALTO | 🟡 MEDIO | ⚪ BAJO | 🔴 CRÍTICO |
| Sin Transacciones | 🔴 ALTO | 🟡 MEDIO | ⚪ BAJO | 🟡 MEDIO |
| Sin Eventos | 🟡 MEDIO | 🟡 MEDIO | ⚪ BAJO | 🔴 ALTO |
| Sin Tests Unitarios | 🔴 ALTO | 🔴 CRÍTICO | 🟡 MEDIO | 🟡 MEDIO |

**Leyenda:**
- 🔴 CRÍTICO: Requiere atención inmediata
- 🔴 ALTO: Problema significativo
- 🟡 MEDIO: Problema moderado
- ⚪ BAJO: Impacto menor

---

## Priorización de Refactorización

### Prioridad 1 (Fase 02)
1. Extraer Services
2. Resolver N+1 Queries
3. Añadir transacciones

### Prioridad 2 (Fase 03)
4. Implementar Strategy Pattern
5. Implementar Observer Pattern
6. Añadir DTOs y validación

### Prioridad 3 (Fase 04)
7. Clean Architecture
8. Dependency Injection apropiada
9. Tests unitarios completos

---

Este catálogo será la base para las siguientes fases de refactorización del libro.
