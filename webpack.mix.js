let mix = require('laravel-mix')
let NovaExtension = require('laravel-nova-devtool')

require('mix-tailwindcss')

mix.extend('nova', new NovaExtension())

mix
  .setPublicPath('dist')
  .js('resources/js/tool.js', 'js')
  .vue({ version: 3 })
  .postCss('resources/css/tool.css', 'css')
  .tailwind()
  .nova('digital-creative/column-toggler')
