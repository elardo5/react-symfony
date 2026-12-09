<?php

function symfonyLspBridgeTwigSection(SymfonyLspBridgeContext $context): array
{
$paths = [];
$globals = [];
$callables = [];
$warnings = [];
$complete = true;
if (class_exists(Twig\Environment::class)) {
try {
$application = $context->application();
if (!$application->has('debug:twig')) {
$complete = false;
$warnings[] = 'The debug:twig command is unavailable.';
} else {
$twig = symfonyLspBridgeRunJsonCommand($application, [
'command' => 'debug:twig',
'--format' => 'json',
...$context->commandOptions(),
]);
foreach (is_array($twig['globals'] ?? null) ? array_keys($twig['globals']) : [] as $name) {
if (is_string($name)) {
$globals[] = $name;
}
}
foreach (is_array($twig['loader_paths'] ?? null) ? $twig['loader_paths'] : [] as $namespace => $loaderPaths) {
foreach (is_array($loaderPaths) ? $loaderPaths : [] as $path) {
if (is_string($namespace) && is_string($path)) {
$paths[] = ['namespace' => $namespace, 'path' => $path];
}
}
}
}
if ([] === $paths) {


$paths = symfonyLspBridgeTwigLoaderPaths($application);
}
if ([] === $paths) {
$paths = symfonyLspBridgeTwigConventionPaths($context);
}

$paths = array_merge(symfonyLspBridgeSyliusThemePaths($context), $paths);
} catch (Throwable $error) {
$context->addError('twig', $error);
}
try {
$application = $context->application();
if ($application->has('debug:twig')) {
$environment = symfonyLspBridgeTwigEnvironment($application);
if (null === $environment) {
$warnings[] = 'The Twig callables are unavailable.';
} else {
$callables = symfonyLspBridgeTwigCallables($environment);
}
}
} catch (Throwable) {
$warnings[] = 'The Twig callables could not be listed.';
}
}
$paths = array_values(array_unique($paths, SORT_REGULAR));


usort($paths, static fn (array $a, array $b): int => $a['namespace'] <=> $b['namespace']);
sort($globals);

return [
'complete' => $complete,
'paths' => $paths,
'globals' => $globals,
'callables' => $callables,
'warnings' => $warnings,
];
}





function symfonyLspBridgeTwigEnvironment(object $application): ?Twig\Environment
{
if (!$application->has('debug:twig')) {
return null;
}
$command = $application->find('debug:twig');
if ($command instanceof Symfony\Component\Console\Command\LazyCommand) {
$command = $command->getCommand();
}
foreach ((new ReflectionObject($command))->getProperties() as $property) {
$value = $property->isInitialized($command) ? $property->getValue($command) : null;
if ($value instanceof Twig\Environment) {
return $value;
}
}

return null;
}






function symfonyLspBridgeTwigCallables(Twig\Environment $environment): array
{
$callables = [];
foreach (['function' => $environment->getFunctions(), 'filter' => $environment->getFilters()] as $kind => $definitions) {
foreach ($definitions as $definition) {
if (!is_object($definition) || !method_exists($definition, 'getName') || !method_exists($definition, 'getCallable')) {
continue;
}
$name = $definition->getName();
if (!is_string($name) || str_contains($name, '*')) {
continue;
}
try {
$method = symfonyLspBridgeTwigCallableMethod($definition->getCallable());
} catch (Throwable) {
continue;
}
if (null === $method) {
continue;
}
$callable = ['kind' => $kind, 'name' => $name, ...$method];
foreach ([
'needsCharset' => 'needsCharset',
'needsEnvironment' => 'needsEnvironment',
'needsContext' => 'needsContext',
'needsIsSandboxed' => 'needsIsSandboxed',
'variadic' => 'isVariadic',
] as $option => $getter) {
if (method_exists($definition, $getter)) {
$callable[$option] = (bool) $definition->$getter();
}
}
$callables[] = $callable;
}
}
usort($callables, static fn (array $a, array $b): int => [$a['kind'], $a['name']] <=> [$b['kind'], $b['name']]);

return $callables;
}




function symfonyLspBridgeTwigCallableMethod(mixed $callable): ?array
{
$class = null;
$method = null;
if ($callable instanceof Closure) {
$function = new ReflectionFunction($callable);
$scope = method_exists($function, 'getClosureCalledClass') ? $function->getClosureCalledClass() : null;
$scope ??= null !== $function->getClosureThis() ? new ReflectionObject($function->getClosureThis()) : $function->getClosureScopeClass();
if (null === $scope) {
return null;
}
[$class, $method] = [$scope->getName(), $function->getName()];
} elseif (is_array($callable) && 2 === count($callable) && is_string($callable[1] ?? null)) {
$target = $callable[0] ?? null;
$class = is_object($target) ? get_class($target) : $target;
$method = $callable[1];
} elseif (is_string($callable) && 1 === substr_count($callable, '::')) {
[$class, $method] = explode('::', $callable);
} elseif (is_object($callable) && method_exists($callable, '__invoke')) {
[$class, $method] = [get_class($callable), '__invoke'];
}
if (!is_string($class) || !is_string($method) || !class_exists($class) || !method_exists($class, $method)) {
return null;
}
$classReflection = new ReflectionClass($class);
if ($classReflection->isAnonymous()) {
return null;
}
$reflection = $classReflection->getMethod($method);
$file = $reflection->getFileName();
if (!is_string($file) || !is_file($file)) {
return null;
}

return [
'class' => $classReflection->getName(),
'method' => $reflection->getName(),
'declaringClass' => symfonyLspBridgeTwigMethodDeclaringClass($reflection->getDeclaringClass(), $reflection->getName(), $file),
'file' => $file,
];
}





function symfonyLspBridgeTwigMethodDeclaringClass(ReflectionClass $class, string $method, string $file): string
{
if ($class->getFileName() === $file) {
return $class->getName();
}
foreach ($class->getTraits() as $trait) {
if ($trait->hasMethod($method)) {
return symfonyLspBridgeTwigMethodDeclaringClass($trait, $method, $file);
}
}

return $class->getName();
}





function symfonyLspBridgeTwigLoaderPaths(object $application): array
{
$paths = [];
try {
$environment = symfonyLspBridgeTwigEnvironment($application);
if (null === $environment) {
return [];
}
foreach (symfonyLspBridgeTwigFilesystemLoaders($environment->getLoader()) as $loader) {
foreach ($loader->getNamespaces() as $namespace) {
foreach ($loader->getPaths($namespace) as $path) {
if (is_string($path) && '' !== $path) {
$paths[] = [
'namespace' => Twig\Loader\FilesystemLoader::MAIN_NAMESPACE === $namespace ? '(None)' : '@'.$namespace,
'path' => $path,
];
}
}
}
}
} catch (Throwable) {
return [];
}

return $paths;
}





function symfonyLspBridgeTwigFilesystemLoaders(object $loader, array &$visited = [], int $depth = 0): array
{
if ($depth > 5 || in_array($loader, $visited, true)) {
return [];
}
$visited[] = $loader;
if ($loader instanceof Twig\Loader\FilesystemLoader) {
return [$loader];
}
$loaders = [];
if ($loader instanceof Twig\Loader\ChainLoader) {
foreach ($loader->getLoaders() as $inner) {
$loaders = array_merge($loaders, symfonyLspBridgeTwigFilesystemLoaders($inner, $visited, $depth + 1));
}

return $loaders;
}
foreach ((new ReflectionObject($loader))->getProperties() as $property) {
$value = $property->isInitialized($loader) ? $property->getValue($loader) : null;
foreach (is_array($value) ? $value : [$value] as $candidate) {
if ($candidate instanceof Twig\Loader\LoaderInterface) {
$loaders = array_merge($loaders, symfonyLspBridgeTwigFilesystemLoaders($candidate, $visited, $depth + 1));
}
}
}

return $loaders;
}






function symfonyLspBridgeTwigConventionPaths(SymfonyLspBridgeContext $context): array
{
$paths = [];
$project = rtrim($context->project(), '/\\');
$defaultPath = $project.'/templates';
try {
$configuration = $context->configuration('twig');
if (is_string($configuration['default_path'] ?? null) && '' !== $configuration['default_path']) {
$defaultPath = $configuration['default_path'];
}
foreach (is_array($configuration['paths'] ?? null) ? $configuration['paths'] : [] as $path => $namespace) {
if (!is_string($path) || '' === $path) {
continue;
}
$paths[] = [
'namespace' => is_string($namespace) && '' !== $namespace ? '@'.ltrim($namespace, '@') : '(None)',
'path' => $path,
];
}
} catch (Throwable) {
}
try {
$kernel = $context->kernel();
if (method_exists($kernel, 'getBundles')) {
foreach ($kernel->getBundles() as $bundle) {
if (!is_object($bundle) || !method_exists($bundle, 'getName') || !method_exists($bundle, 'getPath')) {
continue;
}
$bundleName = (string) $bundle->getName();
$namespace = '@'.(str_ends_with($bundleName, 'Bundle') ? substr($bundleName, 0, -6) : $bundleName);
$bundlePath = rtrim((string) $bundle->getPath(), '/\\');
$directories = [];
if (is_dir($directory = $project.'/templates/bundles/'.$bundleName)) {
$directories[] = $directory;
}
if (is_dir($directory = $bundlePath.'/Resources/views') || is_dir($directory = $bundlePath.'/templates')) {
$directories[] = $directory;
}
foreach ($directories as $directory) {
$paths[] = ['namespace' => $namespace, 'path' => $directory];
}
if ([] !== $directories) {



$paths[] = ['namespace' => '@!'.substr($namespace, 1), 'path' => end($directories)];
}
}
}
} catch (Throwable) {
}
if (is_dir($defaultPath)) {
$paths[] = ['namespace' => '(None)', 'path' => $defaultPath];
}

return $paths;
}
