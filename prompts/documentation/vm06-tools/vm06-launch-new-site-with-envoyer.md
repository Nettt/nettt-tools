# Launch Site with Envoyer

## Launch a new site

1) Nedcenter: Add a A record to for the domain
2) Login on ```vm06```
3) Run ```sudo sh addsite.sh {site_prefix}.n3ttt.nl {site_prefix}``` this creates all files and ssl certificates
4) Go to www.envoyer.com and login
5) Add a new project
   - Name: Name of the project
   - Type: Laravel Lumen
   - Sourcecontrol: Bitbucker
   - Repository: nettt/{site_prefix}.git
   - Branch: main
6) Go to tab server then Add server
   - Name: VM06
   - Hostname: 78.41.77.212 (the IPv4 address of vm06; `vm06.nettt.nl` makes Envoyer connect over IPv6, which vm06 blocks for SSH)
   - Port: 22222
   - Connect as: nettt
   - Recieves Code Deployment: Yes
   - Project path: /srv/www/sites/{site_prefix}.n3ttt.nl
   - PHP version: 8.3
   - PHP path: php
7) Then you get a SSH key that needs to be added to the server
   - On VM06 go to ```/home/nettt/.ssh/authorized_keys```
   - Terminal: ```sudo nano authorized_keys```
   - Paste the SSH key from Envoyer on a new line (also add the comment)
   - Save: CTRL+O and ENTER
   - Exit: CTRL+X
8) In envoyer check if the server is accepted
9) Copy the environment (.env) variables from your project (just the needed/changed ones) and copy them ish n the ```Manage environment``` button. You need to set a key. For now use ```test```
9) Go to the deployment hooks and copy Hooks from ```Statamic Starter```
10) Open both of the hooks and set the server checkbox to VM06
11) BE AWARE!!! Make sure that in the environment .env (local and on the server settings) variables the ```REMOTE_SITE_FOLDER``` is set to the site name folder ```{site_prefix}.n3ttt.nl```
12) Now you can run ```deploy``` in the admin panel this will create the default folder structure.
    - If it generates error please check ERROR DEPLOYMENT for solutions
13) When finished check the local .env if the REMOTE_SITE_FOLDER is set correctly and then run ```sh pushcontent.sh``` to push your local content/files to the server.
14) When everything is working go to the project settings > source control > check Deploy when code is pushed and hit save.

## ERRORS DEPLOYMENT

## Probleem met rechten op vm06
Als je addsite.sh gebruikt kan het voorkomen dat de rechten van de map op ```root root``` komen te staan terwijl dit ```nettt nettt``` hoort te zijn. Dit kan eenbvoudig opgelost worden door:
1) Eerst in te loggen als root ```sudo -i``` 
2) En dan het volgende command uit te voeren ```chown -R nettt:nettt /srv/www/sites/{site_prefix}.n3ttt.nl```
3) De rechten staan nu goed

## Public directory
Het komt soms voor dat de public directory nog niet gesymlinkt is. Deploy de site dan opnieuw of run ``` php artisan nettt:start ``` en dan ```deploy``` op de server
