# Nettt Tools Package

Create a package that runs deployment scripts and adds AI skills to a Laravel (custom) or Statamic project.

## Requirments

- Laravel 12 (or higher)
- Laravel Boost 2 (or higher)
- Laravel prompts (for terminal choices)

## Whats does it need to do

- Deployment
  - Command: php artisan nettt:start looks for env (local or production) and type (custom laravel or statamic) and ask the user what task todo.
  - Local
    - Laravel
      - Pull: Downloads the database and assets from server and make them available in local env
      - Release: Checks if everything is pushed and makes a Release with version number (major, minor, bugfix) to the main branche. This triggers Laravel Envoyer to release the site on our server.
      - We don't have script for this already
    - Statamic:
      - Pull: Pulls all content (content, forms settings, form entries, globals, assets) from the live server to local
      - Release: the same as the Laravel Release
      - There are scripts (we already use) available in the @prompts/statamic-scripts directory. But we want to do it not with sh but with a laravel command.  - Productions
    - Laravel
      - Deploy (flag --deploy): start the deployment of the project on the server: migrate, symlinks (configurable), clears cache
      - Optimize (flag --optimize): optimize the cache (php artisan optimize)
      - We don't have script for this already
    - Statamic
      - Deploy (flag --deploy): start the deployment of the project on the server: symlinks (configurable), clears cache
      - Optimize (flag --optimize): optimize the cache (php artisan optimize). When static caching is set also warms the cache
      - There are scripts (we already use) available in the @prompts/statamic-scripts directory. But we want to do it not with sh but with a laravel command.
- Skills
  - Skill need to be available for Laravel Boost, Claude code and other AI agents
  - My skills are available in ˜/.claude/skills directory please copy them
- Documentation (readme.md)
  - Add install instructions 
  - Explain all functions and skills for my developers

# Todo
- Create a plan to make this package and ask me questions if needed
- Add Pest tests for the functions
- Optimize the scripts with Laravel Pint and use the Laravel simplifier agent to optimize the code
- Commit each step you make in the main branche for now
- 

