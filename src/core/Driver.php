<?php
/**
 * @desc Driver.php
 * @author cdyun(121625706@qq.com)
 * @date 2025/9/23 22:55
 */
declare (strict_types=1);

namespace Cdyun\WebmanCache\core;

use Closure;
use DateInterval;
use DateTime;
use DateTimeInterface;
use Exception;
use Psr\SimpleCache\InvalidArgumentException;
use think\Container;
use throwable;

/**
 * 缓存基础类
 */
abstract class Driver implements CacheHandlerInterface
{
    /**
     * 驱动句柄
     * @var object|null
     */
    protected ?object $handler = null;

    /**
     * 缓存读取次数
     * @var integer
     */
    protected int $readTimes = 0;

    /**
     * 缓存写入次数
     * @var integer
     */
    protected int $writeTimes = 0;

    /**
     * 缓存参数
     * @var array
     */
    protected array $options = [];

    /**
     * 缓存标签
     * @var array
     */
    protected array $tag = [];

    /**
     * 获取实际的缓存标识
     * @access public
     * @param string $name 缓存名
     * @return string
     * @author cdyun(121625706@qq.com)
     */
    public function getCacheKey(string $name): string
    {
        return $this->options['prefix'] . $name;
    }

    /**
     * 读取缓存并删除
     * @access public
     * @param string $name 缓存变量名
     * @return mixed
     * @author cdyun(121625706@qq.com)
     */
    public function pull(string $name): mixed
    {
        $result = $this->get($name, false);

        if ($result) {
            $this->delete($name);
            return $result;
        }
        return null;
    }

    /**
     * 追加TagSet数据
     * @access public
     * @param string $name 缓存变量名
     * @param mixed $value 存储数据
     * @return void
     * @author cdyun(121625706@qq.com)
     */
    public function append(string $name, mixed $value): void
    {
        $this->push($name, $value);
    }

    /**
     * 追加（数组）缓存
     * @access public
     * @param string $name 缓存变量名
     * @param mixed $value 存储数据
     * @return void
     * @author cdyun(121625706@qq.com)
     */
    public function push(string $name, mixed $value): void
    {
        $item = $this->get($name, []);

        if (!is_array($item)) {
            throw new \InvalidArgumentException('only array cache can be push');
        }

        $item[] = $value;

        if (count($item) > 1000) {
            array_shift($item);
        }

        $item = array_unique($item);

        $this->set($name, $item);
    }

    /**
     * 如果不存在则写入缓存
     * @access public
     * @param string $name 缓存变量名
     * @param mixed $value 存储数据
     * @param DateInterval|DateTimeInterface|int|null $expire 有效时间 0为永久
     * @return mixed
     * @throws Throwable
     * @author cdyun(121625706@qq.com)
     */
    public function remember(string $name, mixed $value, DateInterval|DateTimeInterface|null|int $expire = null): mixed
    {
        if ($this->has($name)) {
            if (($hit = $this->get($name)) !== null) {
                return $hit;
            }
        }

        $time = time();

        while ($time + 5 > time() && $this->has($name . '_lock')) {
            // 存在锁定则等待
            usleep(200000);
        }

        try {
            // 锁定
            $this->set($name . '_lock', true);

            if ($value instanceof Closure) {
                // 获取缓存数据
                $value = Container::getInstance()->invokeFunction($value);
            }

            // 缓存数据
            $this->set($name, $value, $expire);

            // 解锁
            $this->delete($name . '_lock');
        } catch (Exception|throwable $e) {
            $this->delete($name . '_lock');
            throw $e;
        }

        return $value;
    }

    /**
     * 缓存标签
     * @access public
     * @param array|string $name 标签名
     * @return TagSet
     * @author cdyun(121625706@qq.com)
     */
    public function tag(array|string $name): TagSet
    {
        $name = (array)$name;
        $key = implode('-', $name);

        if (!isset($this->tag[$key])) {
            $this->tag[$key] = new TagSet($name, $this);
        }

        return $this->tag[$key];
    }

    /**
     * 获取标签包含的缓存标识
     * @access public
     * @param string $tag 标签标识
     * @return array
     * @throws InvalidArgumentException
     * @author cdyun(121625706@qq.com)
     */
    public function getTagItems(string $tag): array
    {
        $name = $this->getTagKey($tag);
        return $this->get($name, []);
    }

    /**
     * 获取实际标签名
     * @access public
     * @param string $tag 标签名
     * @return string
     * @author cdyun(121625706@qq.com)
     */
    public function getTagKey(string $tag): string
    {
        return $this->options['tag_prefix'] . md5($tag);
    }

    /**
     * 返回句柄对象，可执行其它高级方法
     *
     * @return object|null
     * @author cdyun(121625706@qq.com)
     */
    public function handler(): ?object
    {
        return $this->handler;
    }

    /**
     * 返回缓存读取次数
     * @return int
     * @deprecated
     * @access public
     * @author cdyun(121625706@qq.com)
     */
    public function getReadTimes(): int
    {
        return $this->readTimes;
    }

    /**
     * 返回缓存写入次数
     * @return int
     * @deprecated
     * @access public
     * @author cdyun(121625706@qq.com)
     */
    public function getWriteTimes(): int
    {
        return $this->writeTimes;
    }

    /**
     * 读取缓存
     * @access public
     * @param iterable $keys 缓存变量名
     * @param mixed|null $default 默认值
     * @return iterable
     * @author cdyun(121625706@qq.com)
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $result = [];

        foreach ($keys as $key) {
            $result[$key] = $this->get($key, $default);
        }

        return $result;
    }

    /**
     * 写入缓存
     * @access public
     * @param iterable $values 缓存数据
     * @param DateInterval|DateTimeInterface|int|null $ttl 有效时间 0为永久
     * @return bool
     * @author cdyun(121625706@qq.com)
     */
    public function setMultiple(iterable $values, DateInterval|DateTimeInterface|null|int $ttl = null): bool
    {
        foreach ($values as $key => $val) {
            $result = $this->set($key, $val, $ttl);

            if (false === $result) {
                return false;
            }
        }

        return true;
    }

    /**
     * 删除缓存
     * @param iterable $keys
     * @return bool
     * @author cdyun(121625706@qq.com)
     */
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $result = $this->delete($key);

            if (false === $result) {
                return false;
            }
        }

        return true;
    }

    public function __call($method, $args)
    {
        return call_user_func_array([$this->handler, $method], $args);
    }

    /**
     * 获取有效期
     * @access protected
     * @param integer|DateInterval|DateTimeInterface $expire 有效期
     * @return int
     * @author cdyun(121625706@qq.com)
     */
    protected function getExpireTime(int|DateInterval|DateTimeInterface $expire): int
    {
        if ($expire instanceof DateTimeInterface) {
            $expire = $expire->getTimestamp() - time();
        } elseif ($expire instanceof DateInterval) {
            $expire = DateTime::createFromFormat('U', (string)time())
                    ->add($expire)
                    ->format('U') - time();
        }

        return $expire;
    }

    /**
     * 序列化数据
     * @access protected
     * @param mixed $data 缓存数据
     * @return string
     * @author cdyun(121625706@qq.com)
     */
    protected function serialize(mixed $data): string
    {
        if (is_numeric($data)) {
            return (string)$data;
        }

        $serialize = $this->options['serialize'][0] ?? "serialize";

        return $serialize($data);
    }

    /**
     * 反序列化数据
     * @access protected
     * @param string $data 缓存数据
     * @return mixed
     * @author cdyun(121625706@qq.com)
     */
    protected function unserialize(string $data)
    {
        if (is_numeric($data)) {
            return $data;
        }

        $unserialize = $this->options['serialize'][1] ?? "unserialize";

        return $unserialize($data);
    }

}
