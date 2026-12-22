<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$samples = ['int' => 42, 'string' => 'Dữ liệu mẫu', 'bool' => true, 'array' => ['a' => 1]];
$count = 0;
foreach (glob(__DIR__ . '/../../Models/*.php') as $file) {
    require_once $file;
    $class = new ReflectionClass('App\\Model\\' . basename($file, '.php'));
    $model = $class->newInstance();
    $fields = $class->getProperties();
    if (!$fields || count($class->getMethods()) !== 2 * count($fields)) {
        throw new RuntimeException("{$class->name} chỉ được có getter và setter cho từng trường.");
    }

    foreach ($fields as $field) {
        $type = $field->getType();
        $name = str_replace('_', '', ucwords($field->name, '_'));
        $get = 'get' . $name;
        $set = 'set' . $name;
        if (!$field->isPrivate() || $field->isStatic() || !$type instanceof ReflectionNamedType
            || (string) $class->getMethod($get)->getReturnType() !== (string) $type
            || (string) $class->getMethod($set)->getParameters()[0]->getType() !== (string) $type) {
            throw new RuntimeException("Kiểm tra kiểu và phạm vi của {$class->name}::$field->name");
        }

        $values = [$samples[$type->getName()]];
        if ($type->allowsNull()) {
            $values[] = null;
        }
        foreach ($values as $value) {
            if ($model->$set($value) !== $model || $model->$get() !== $value) {
                throw new RuntimeException("Sai dữ liệu tại {$class->name}::$field->name");
            }
        }
        $count++;
    }
}

echo "Đã kiểm tra $count cặp getter và setter." . PHP_EOL;
