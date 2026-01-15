# 🏚️ Fase 00: Código Legacy - Symfony 6 E-commerce

Este es el **punto de partida** del proyecto de refactorización para el libro técnico. Contiene código Symfony 6 **intencionalmente mal diseñado** con problemas típicos de proyectos legacy.

## 📋 ¿Qué contiene este proyecto?

### Entities (Doctrine ORM)
- **User**: Usuario del sistema (id, email, name, country)
- **Product**: Productos disponibles (id, name, price, stock, category)
- **Order**: Pedidos realizados (id, user, subtotal, tax, shipping, total, status, createdAt)
- **OrderItem**: Items de cada pedido (id, order, product, quantity, price, total)

### API Endpoints

#### `POST /api/orders`
Crear un nuevo pedido.

**Request body:**
```json
{
    "user_id": 1,
    "shipping_type": "standard",
    "items": [
        {
            "product_id": 1,
            "quantity": 2
        },
        {
            "product_id": 3,
            "quantity": 1
        }
    ]
}
```

**Response:** `201 Created` con datos del pedido creado

#### `GET /api/orders/{id}`
Obtener detalles de un pedido.

**Response:** `200 OK` con datos del pedido

#### `POST /api/orders/{id}/cancel`
Cancelar un pedido (restaura el stock).

**Response:** `200 OK` con confirmación

---

## 🚨 Problemas del Código Legacy

Este código tiene **múltiples problemas de diseño** que iremos resolviendo en las siguientes fases:

### ❌ Problemas Identificados:

1. **Controller Monolítico (400+ líneas)**
   - Toda la lógica de negocio en el controller
   - Violación del principio Single Responsibility

2. **Sin Services Separados**
   - No hay separación de responsabilidades
   - Imposible reutilizar lógica

3. **Cálculos Hardcoded**
   - Impuestos: 21% fijo
   - Envíos: Diferentes precios según país y tipo
   - Descuentos: 10% si hay más de 10 items

4. **Sin Validación Apropiada**
   - Validaciones manuales en lugar de usar Symfony Validator
   - No hay DTOs

5. **Código Duplicado**
   - Formateo de respuestas repetido 3 veces
   - Cálculos similares en varios lugares

6. **Difícil de Testear**
   - La lógica está acoplada al controller
   - No se pueden testear servicios de forma aislada

7. **N+1 Queries Problem**
   - Consultas en loops

8. **Sin Patrones de Diseño**
   - No usa Strategy, Repository apropiado, Observer, etc.
   - Lógica en if/else anidados

9. **Mezcla de Responsabilidades**
   - Persistencia + Lógica de negocio + Presentación todo junto

---

## 🛠️ Instalación y Setup

### Requisitos
- PHP 8.1 o superior
- Composer
- MySQL 8.0

### Paso 1: Clonar e instalar dependencias
```bash
cd 00-original
composer install
```

### Paso 2: Configurar base de datos
Edita el archivo `.env` con tus credenciales de MySQL:
```env
DATABASE_URL="mysql://usuario:password@127.0.0.1:3306/db_ecommerce?serverVersion=8.0.32&charset=utf8mb4"
```

### Paso 3: Crear base de datos y tablas
```bash
# Crear la base de datos
php bin/console doctrine:database:create

# Crear las tablas
php bin/console doctrine:schema:create
```

### Paso 4: Cargar datos de prueba (Fixtures)
```bash
php bin/console doctrine:fixtures:load
```

Esto cargará:
- 2 usuarios (john@example.com, jane@example.com)
- 5 productos (laptops, mouse, libros, teclado)

### Paso 5: Ejecutar tests
```bash
# Ejecutar todos los tests
php bin/phpunit

# Ejecutar tests con verbose
php bin/phpunit --testdox
```

**Salida esperada:**
```
OK (7 tests, 33 assertions)
```

**Todos los tests deben pasar ✅**

**Nota:** Los tests usan MySQL y la misma base de datos (`db_ecommerce`) configurada en los pasos anteriores. La configuración está en `phpunit.xml.dist` y las deprecaciones están deshabilitadas para una salida limpia.

---

## 🧪 Tests Incluidos

El proyecto incluye 7 tests funcionales que verifican:

1. ✅ Crear pedido exitosamente
2. ✅ Error cuando falta user_id
3. ✅ Error cuando no hay suficiente stock
4. ✅ Obtener un pedido existente
5. ✅ Cancelar un pedido exitosamente
6. ✅ Error al cancelar pedido ya cancelado
7. ✅ Aplicar descuento por volumen (+10 items)

---

## 📊 Ejemplos de Uso con cURL

### Crear un pedido
```bash
curl -X POST http://localhost:8000/api/orders \
  -H "Content-Type: application/json" \
  -d '{
    "user_id": 1,
    "shipping_type": "standard",
    "items": [
      {"product_id": 1, "quantity": 2},
      {"product_id": 3, "quantity": 1}
    ]
  }'
```

### Obtener pedido
```bash
curl http://localhost:8000/api/orders/1
```

### Cancelar pedido
```bash
curl -X POST http://localhost:8000/api/orders/1/cancel
```

---

## 🎯 Próximos Pasos (Fases del Libro)

Este proyecto legacy será refactorizado en 5 fases:

- **Fase 01**: Añadir tests de caracterización
- **Fase 02**: Extraer Services (PricingService, ShippingService, etc.)
- **Fase 03**: Aplicar patrones (Strategy, Repository, Observer)
- **Fase 04**: Implementar Clean Architecture con DI apropiada
- **Fase 05**: Código limpio, profesional y mantenible

---

## 📝 Notas Importantes

- Este código es **intencionalmente malo** para propósitos educativos
- NO uses este código en producción
- Todos los problemas están documentados con comentarios `❌ PROBLEMA:`
- Los tests están diseñados para verificar que el código funciona, no que esté bien diseñado

---

## 🐛 Troubleshooting

### Error: "Access denied for user"
Verifica tus credenciales de MySQL en el archivo `.env`

### Error: "Table doesn't exist"
Ejecuta: `php bin/console doctrine:schema:create`

### Error: "could not find driver"
Instala el driver de MySQL para PHP:
```bash
# Ubuntu/Debian
sudo apt-get install php8.1-mysql

# Verificar instalación
php -m | grep pdo_mysql
```

### Tests fallan
Los tests usan la misma base de datos (`db_ecommerce`) que el entorno de desarrollo. Para recrear:
```bash
php bin/console doctrine:database:drop --force
php bin/console doctrine:database:create
php bin/console doctrine:schema:create
php bin/console doctrine:fixtures:load
php bin/phpunit
```

### Deprecaciones en los tests
Las deprecaciones están deshabilitadas por defecto en `phpunit.xml.dist`. Para habilitarlas, edita el archivo y cambia:
```xml
<env name="SYMFONY_DEPRECATIONS_HELPER" value="disabled"/>
```
Por:
```xml
<env name="SYMFONY_DEPRECATIONS_HELPER" value="weak"/>
```

---

## 📚 Estructura del Proyecto

```
00-original/
├── bin/
│   └── console              # CLI de Symfony
├── config/
│   ├── packages/            # Configuración de bundles
│   │   ├── doctrine.yaml
│   │   ├── framework.yaml
│   │   └── routing.yaml
│   ├── routes.yaml          # Rutas de la aplicación
│   ├── services.yaml        # Configuración de servicios
│   └── bootstrap.php        # Bootstrap de la aplicación
├── public/
│   └── index.php            # Front controller
├── src/
│   ├── Controller/
│   │   └── OrderController.php   # ❌ Controller monolítico legacy
│   ├── DataFixtures/
│   │   └── AppFixtures.php       # Datos de prueba
│   ├── Entity/
│   │   ├── User.php
│   │   ├── Product.php
│   │   ├── Order.php
│   │   └── OrderItem.php
│   └── Kernel.php           # Kernel de Symfony
├── tests/
│   ├── Controller/
│   │   └── OrderControllerTest.php  # 7 tests funcionales
│   └── bootstrap.php
├── var/                     # Cache y logs
├── .env                     # Variables de entorno
├── composer.json            # Dependencias PHP
├── phpunit.xml.dist         # Configuración de PHPUnit
└── README.md               # Este archivo
```

---

## 📖 Autor

Este proyecto es parte del libro **"Claude Code para desarrolladores"** y está diseñado con fines educativos. 

## 🌐 Web

[www.claudecode.es](https://www.claudecode.es)