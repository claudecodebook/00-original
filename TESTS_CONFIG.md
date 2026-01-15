# 🧪 Configuración de Tests - Guía Técnica

Este documento explica la configuración de tests del proyecto y cómo solucionar problemas comunes.

---

## 📋 Configuración Actual

### Base de Datos
- **Driver:** MySQL (pdo_mysql)
- **Base de datos:** `db_ecommerce` (misma que desarrollo)
- **Configuración:** En `phpunit.xml.dist` línea 26

```xml
<env name="DATABASE_URL" value="mysql://inforob:roberto13@127.0.0.1:3306/db_ecommerce?serverVersion=8.0.32&amp;charset=utf8mb4"/>
```

**Importante:** Los tests usan la **misma base de datos** que el entorno de desarrollo. Esto significa que:
- No necesitas crear una base de datos separada para tests
- Los tests limpian y recrean datos en cada ejecución (ver `OrderControllerTest::setUp()`)
- Cada test tiene su propio `setUp()` que limpia las tablas antes de ejecutar

### Deprecaciones
Las deprecaciones están **deshabilitadas** para una salida limpia:

```xml
<env name="SYMFONY_DEPRECATIONS_HELPER" value="disabled"/>
```

Esto oculta las advertencias de deprecación de Symfony y muestra solo:
```
OK (7 tests, 33 assertions)
```

---

## 🚀 Ejecución de Tests

### Comando básico
```bash
php bin/phpunit
```

### Comando con detalles
```bash
php bin/phpunit --testdox
```

**Salida esperada:**
```
PHPUnit 9.6.x by Sebastian Bergmann and contributors.

Testing Project Test Suite
 ✔ Create order successfully
 ✔ Create order without user id
 ✔ Create order with insufficient stock
 ✔ Get order successfully
 ✔ Cancel order successfully
 ✔ Cannot cancel already cancelled order
 ✔ Volume discount applied

Time: 00:01.234, Memory: 28.00 MB

OK (7 tests, 33 assertions)
```

---

## 🔧 Cómo Funcionan los Tests

### 1. Limpieza Automática (setUp)

Cada test ejecuta este código antes de empezar:

```php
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
```

Esto garantiza que:
- Cada test empieza con una base de datos limpia
- No hay conflictos entre tests
- Los tests son independientes entre sí

### 2. Datos de Prueba

Cada test crea sus propios datos:

```php
private function createTestData(): void
{
    // Usuario de prueba
    $this->testUser = new User();
    $this->testUser->setEmail('test@example.com');
    $this->testUser->setName('Test User');
    $this->testUser->setCountry('ES');
    $this->entityManager->persist($this->testUser);

    // Productos de prueba
    $this->testProduct1 = new Product();
    $this->testProduct1->setName('Product 1');
    $this->testProduct1->setPrice('10.00');
    $this->testProduct1->setStock(100);
    // ...

    $this->entityManager->flush();
}
```

---

## 🐛 Solución de Problemas

### Problema 1: "could not find driver"

**Causa:** No tienes el driver de MySQL (pdo_mysql) instalado.

**Solución Ubuntu/Debian:**
```bash
sudo apt-get install php8.1-mysql
sudo systemctl restart apache2  # o php-fpm
```

**Verificar instalación:**
```bash
php -m | grep pdo_mysql
# Debe mostrar: pdo_mysql
```

---

### Problema 2: Tests fallan con errores de base de datos

**Causa:** La base de datos está corrupta o tiene datos inconsistentes.

**Solución:**
```bash
# Recrear completamente la base de datos
php bin/console doctrine:database:drop --force
php bin/console doctrine:database:create
php bin/console doctrine:schema:create
php bin/console doctrine:fixtures:load

# Ejecutar tests
php bin/phpunit
```

---

### Problema 3: "Table doesn't exist"

**Causa:** Las tablas no se han creado en la base de datos.

**Solución:**
```bash
php bin/console doctrine:schema:create
```

---

### Problema 4: Ver deprecaciones en los tests

Si quieres **ver** las deprecaciones (para depuración), edita `phpunit.xml.dist` línea 20:

**De:**
```xml
<env name="SYMFONY_DEPRECATIONS_HELPER" value="disabled"/>
```

**A:**
```xml
<env name="SYMFONY_DEPRECATIONS_HELPER" value="weak"/>
```

**Salida con deprecaciones:**
```
OK (7 tests, 33 assertions)

Other deprecation notices (11)
  - 5x in OrderControllerTest::testCreateOrderSuccessfully
  - 3x in OrderControllerTest::testGetOrderSuccessfully
  - ...
```

---

### Problema 5: Tests lentos

**Causa:** Los tests usan una base de datos MySQL real, lo que es más lento que SQLite en memoria.

**Opciones para acelerar:**

**Opción 1 - Usar SQLite (más rápido):**
Edita `phpunit.xml.dist` línea 26:
```xml
<env name="DATABASE_URL" value="sqlite:///%kernel.project_dir%/var/test.db"/>
```

**Opción 2 - Optimizar MySQL:**
```bash
# En tu configuración de MySQL (my.cnf):
innodb_flush_log_at_trx_commit = 2
innodb_flush_method = O_DIRECT
```

---

## 📊 Estructura de los Tests

### Archivo: `tests/Controller/OrderControllerTest.php`

```
OrderControllerTest (WebTestCase)
├── setUp()                                 # Limpia BD y crea datos
│   ├── cleanDatabase()                     # DELETE de todas las tablas
│   └── createTestData()                    # Crea User y Products
│
├── testCreateOrderSuccessfully()           # Test 1: Crear pedido OK
├── testCreateOrderWithoutUserId()          # Test 2: Error sin user_id
├── testCreateOrderWithInsufficientStock()  # Test 3: Error sin stock
├── testGetOrderSuccessfully()              # Test 4: Obtener pedido
├── testCancelOrderSuccessfully()           # Test 5: Cancelar pedido
├── testCannotCancelAlreadyCancelledOrder() # Test 6: Error cancelar 2x
├── testVolumeDiscountApplied()             # Test 7: Descuento volumen
│
└── tearDown()                              # Cierra EntityManager
```

---

## 🔍 Verificar Configuración

### Verificar driver MySQL
```bash
php -m | grep pdo_mysql
```

### Verificar conexión a la BD
```bash
php bin/console doctrine:schema:validate
```

**Salida esperada:**
```
[Mapping]  OK - The mapping files are correct.
[Database] OK - The database schema is in sync with the mapping files.
```

### Verificar que los tests están configurados
```bash
php bin/phpunit --list-tests
```

**Salida esperada:**
```
Available test(s):
 - App\Tests\Controller\OrderControllerTest::testCreateOrderSuccessfully
 - App\Tests\Controller\OrderControllerTest::testCreateOrderWithoutUserId
 - App\Tests\Controller\OrderControllerTest::testCreateOrderWithInsufficientStock
 - App\Tests\Controller\OrderControllerTest::testGetOrderSuccessfully
 - App\Tests\Controller\OrderControllerTest::testCancelOrderSuccessfully
 - App\Tests\Controller\OrderControllerTest::testCannotCancelAlreadyCancelledOrder
 - App\Tests\Controller\OrderControllerTest::testVolumeDiscountApplied
```

---

## 📝 Resumen de Archivos de Configuración

| Archivo | Propósito | Línea clave |
|---------|-----------|-------------|
| `phpunit.xml.dist` | Configuración de PHPUnit | 26 (DATABASE_URL) |
| `phpunit.xml.dist` | Deprecaciones | 20 (SYMFONY_DEPRECATIONS_HELPER) |
| `.env` | Config desarrollo | 26 (DATABASE_URL) |
| `tests/bootstrap.php` | Bootstrap de tests | - |
| `config/packages/doctrine.yaml` | Config Doctrine | - |

---

## ✅ Checklist de Tests

Antes de ejecutar los tests, asegúrate de:

- [ ] PHP 8.1+ instalado con pdo_mysql
- [ ] MySQL corriendo
- [ ] Base de datos `db_ecommerce` creada
- [ ] Schema creado (tablas existentes)
- [ ] `composer install` ejecutado
- [ ] `phpunit.xml.dist` configurado correctamente

**Comando de validación completo:**
```bash
php -m | grep pdo_mysql && \
php bin/console doctrine:schema:validate && \
php bin/phpunit --testdox
```

---

## 🎯 Mejoras Futuras (Fase 01)

En la Fase 01 del libro añadiremos:
- Tests de caracterización adicionales
- Tests para reglas de negocio específicas
- Tests con diferentes países y tipos de envío
- Tests para todos los edge cases
- Code coverage completo

---

**Fecha:** 2025-12-03  
**Versión:** Fase 00 - Configuración Legacy  
**Estado:** ✅ Funcionando correctamente
