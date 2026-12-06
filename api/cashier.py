{
  "functions": {
    "api/*.php": {
      "runtime": "vercel-php@0.7.2"
    }
  },
  "routes": [
    {
      "src": "/api/cashier",
      "dest": "/api/cashier.py"
    },
    {
      "src": "/(.*)",
      "dest": "/api/index.php"
    }
  ]
}
