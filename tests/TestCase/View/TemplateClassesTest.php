<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use App\Test\TestCase\AppTestCase;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every class a template names exists under that name.
 *
 * A template has no namespace, so a class of ours needs its `use` line. Without it nothing complains
 * until the line runs: PHPStan does not read templates, and a line inside an `if` or a `foreach` waits
 * for the data that reaches it. The registration confirmation page crashed that way (FB-0053).
 *
 * Nor does a template declare a function: drawn a second time in one process, it cannot declare it again.
 */
class TemplateClassesTest extends AppTestCase
{
    public function testEveryClassATemplateNamesExistsAndNoFunctionIsDeclared(): void
    {
        $parser = (new ParserFactory())->createForHostVersion();
        $finder = new NodeFinder();
        $read = 0;
        $missing = [];
        $functions = [];
        $folders = [ROOT . DS . 'templates', ...(glob(ROOT . DS . 'plugins' . DS . '*' . DS . 'templates') ?: [])];
        foreach ($folders as $folder) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS),
            );
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $read++;
                $code = $parser->parse((string)file_get_contents($file->getPathname())) ?? [];
                $code = (new NodeTraverser(new NameResolver()))->traverse($code);

                foreach ($finder->findInstanceOf($code, Function_::class) as $function) {
                    $functions[] = substr($file->getPathname(), strlen(ROOT) + 1) . ' ' . $function->name;
                }

                // A function or a constant is a name as well, and falls back to the global one.
                $others = [];
                foreach ($finder->find($code, fn($n) => $n instanceof FuncCall || $n instanceof ConstFetch) as $node) {
                    $others[spl_object_id($node->name)] = true;
                }
                foreach ($finder->findInstanceOf($code, Name\FullyQualified::class) as $name) {
                    $class = $name->toString();
                    if (
                        !isset($others[spl_object_id($name)])
                        && !class_exists($class) && !interface_exists($class) && !trait_exists($class)
                    ) {
                        $missing[] = substr($file->getPathname(), strlen(ROOT) + 1)
                            . ':' . $name->getStartLine() . ' ' . $class;
                    }
                }
            }
        }

        $this->assertGreaterThan(300, $read, 'The templates were not found');
        $this->assertSame([], $functions, 'Drawn twice, a template that declares a function stops PHP: $name = function');
        $this->assertSame([], $missing, 'A template imports the classes it names: use App\Lib\LocalDate;');
    }
}
