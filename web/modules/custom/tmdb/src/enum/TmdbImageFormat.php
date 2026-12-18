<?php

namespace Drupal\tmdb\enum;

/**
 * TMDb image formats available to builders and templates.
 *
 * Keep all formats during refactoring, including sizes with no current callers.
 */
enum TmdbImageFormat: string {

  case original = 'original';
  case w45 = '45';
  case w92 = '92';
  case w154 = '154';
  case w185 = '185';
  case w200 = '200';
  case w300 = '300';
  case w342 = '342';
  case w400 = '400';
  case w500 = '500';
  case w780 = '780';

}
