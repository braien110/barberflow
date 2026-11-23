<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <main>
        <form action="../backend/login.php" method="post">
            <div>
                <label for="email">Email</label>
                <input type="email" id="email" name="email">
            </div>
            <div>
               <label for="senha">Senha</label>
                <input type="password" id="senha" name="senha">
            </div>
            <button type="submit">Enviar</button>
        </form>
    </main>
</body>
</html>