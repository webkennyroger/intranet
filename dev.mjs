// Sobe o ambiente de desenvolvimento num terminal só: servidor do Laravel + Vite.
// Roda via "composer run dev". O Composer exporta PHP_BINARY com o PHP que o executa (p.ex. o 8.5
// do Herd); sem ele, cai para o "php" do PATH, que pode ser outra versão.
// Sem worker de fila: a aplicação não usa filas (QUEUE_CONNECTION=sync).
import { concurrently } from 'concurrently';

const php = process.env.PHP_BINARY || 'php';

const { result } = concurrently(
    [
        { command: `"${php}" artisan serve`, name: 'server', prefixColor: '#93c5fd' },
        { command: 'npm run dev', name: 'vite', prefixColor: '#fdba74' },
    ],
    {
        cwd: import.meta.dirname,
        // Se um dos dois falhar, derruba o outro (o Ctrl+C já encerra os dois).
        killOthersOn: ['failure'],
    },
);

result.catch(() => {
    process.exitCode = 1;
});
